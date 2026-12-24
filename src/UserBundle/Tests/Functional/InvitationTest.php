<?php

declare(strict_types=1);

/*
 * This file is part of SolidInvoice project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace SolidInvoice\UserBundle\Tests\Functional;

use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Entity\CompanyUser;
use SolidInvoice\CoreBundle\Test\Factory\CompanyFactory;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Enum\SignupMethod;
use SolidInvoice\UserBundle\Onboarding\Manager\OnboardingManager;
use SolidInvoice\UserBundle\Repository\UserRepository;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Email;

/**
 * The whole way through, with registration closed (the default): the form, the email and its link.
 */
#[Group('functional')]
final class InvitationTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private const string EMAIL = 'invited@acmeplumbing.co.za';

    #[After]
    public function resetNow(): void
    {
        CarbonImmutable::setTestNow();
    }

    public function testAnInvitedPersonSignsUpAndJoinsTheCompany(): void
    {
        $client = $this->bootClient();
        $link = $this->invite($client);

        $this->signUp($client, $link);

        self::assertResponseRedirects();
        $client->followRedirect();
        $client->request(Request::METHOD_GET, '/users');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString(self::EMAIL, (string) $client->getResponse()->getContent());

        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => self::EMAIL]);
        self::assertInstanceOf(User::class, $user);
        self::assertTrue($user->isEnabled());
        self::assertSame(SignupMethod::Invitation, $user->getSignupMethod());
        self::assertSame(['member'], $this->rolesOf($user));
        self::assertTrue(self::getContainer()->get(OnboardingManager::class)->isOnboardingComplete($user));

        // The link works once.
        $client->request(Request::METHOD_GET, '/logout');
        $client->getCookieJar()->clear();
        $client->request(Request::METHOD_GET, $link);
        self::assertResponseStatusCodeSame(Response::HTTP_GONE);
    }

    public function testTheTermsHaveToBeAccepted(): void
    {
        $client = $this->bootClient();

        $this->signUp($client, $this->invite($client), acceptTerms: false);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        UserFactory::assert()->notExists(['email' => self::EMAIL]);
    }

    public function testSomeoneWithAnAccountJoinsASecondCompany(): void
    {
        // Before anyone signs in: creating a company puts it in scope.
        $otherCompany = CompanyFactory::createOne();
        $user = $this->inCompany($otherCompany, static fn (): User => UserFactory::createOne(['email' => self::EMAIL, 'companies' => [$otherCompany]]));
        $client = $this->bootClient();
        $link = $this->invite($client);
        $client->getCookieJar()->clear();
        $client->loginUser($user);

        $crawler = $client->request(Request::METHOD_GET, $link);
        self::assertResponseIsSuccessful();
        $client->submit($crawler->filter('form[method="post"]')->last()->form());

        self::assertResponseRedirects();
        self::assertCount(2, $this->rolesOf($user));
    }

    public function testAnExpiredLinkDoesNotWork(): void
    {
        $client = $this->bootClient();
        $link = $this->invite($client);
        $client->getCookieJar()->clear();

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addDays(7)->addMinute());
        $client->request(Request::METHOD_GET, $link);

        self::assertResponseStatusCodeSame(Response::HTTP_GONE);
    }

    public function testAnInvitationCanBeSentAgainAndRevoked(): void
    {
        $client = $this->bootClient();
        $oldLink = $this->invite($client);

        $crawler = $client->request(Request::METHOD_GET, '/users');
        $client->submit($crawler->filter('form[action$="/resend"]')->form());
        $newLink = $this->emailedLink();
        self::assertNotSame($oldLink, $newLink);

        $crawler = $client->request(Request::METHOD_GET, '/users');
        $client->submit($crawler->filter('form[action$="/revoke"]')->form());
        self::assertResponseRedirects('/users');

        $client->getCookieJar()->clear();
        $client->request(Request::METHOD_GET, $newLink);
        self::assertResponseStatusCodeSame(Response::HTTP_GONE);
    }

    public function testInvitationsOfAnotherCompanyAreNotListed(): void
    {
        $otherCompany = CompanyFactory::createOne();
        $client = $this->bootClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist(new Invitation($em->getReference(Company::class, $otherCompany->getId()), 'elsewhere@acmeplumbing.co.za', 'member', str_repeat('a', 64), null, CarbonImmutable::now()->addDay()));
        $em->flush();

        $client->request(Request::METHOD_GET, '/users');

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('elsewhere@acmeplumbing.co.za', (string) $client->getResponse()->getContent());
    }

    public function testAMemberCannotRemoveAnotherMember(): void
    {
        $client = $this->bootClient();
        $colleague = UserFactory::createOne(['companies' => [$this->managedCompany()]]);
        $membership = self::getContainer()->get(EntityManagerInterface::class)->getRepository(CompanyUser::class)->findOneBy(['user' => $colleague]);
        self::assertInstanceOf(CompanyUser::class, $membership);
        $token = $client->request(Request::METHOD_GET, '/users/invite')->filter('form[action$="/tenant/invitations"] input[name="_token"]')->attr('value');

        foreach (['remove', 'deactivate', 'transfer'] as $action) {
            $client->request(Request::METHOD_POST, "/tenant/members/{$membership->getId()}/{$action}", ['_token' => $token]);
        }

        self::assertSame(['member'], $this->rolesOf($colleague));
    }

    private function bootClient(): KernelBrowser
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->disableReboot();
        $client->loginUser(UserFactory::createOne(['companies' => [$this->managedCompany()]]));

        return $client;
    }

    private function managedCompany(): Company
    {
        $company = self::getContainer()->get(EntityManagerInterface::class)->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);

        return $company;
    }

    /**
     * @return string the path the invitation email links to
     */
    private function invite(KernelBrowser $client): string
    {
        $crawler = $client->request(Request::METHOD_GET, '/users/invite');
        self::assertResponseIsSuccessful();
        $client->submit($crawler->filter('form[action$="/tenant/invitations"]')->form(['email' => self::EMAIL]));
        self::assertResponseRedirects('/users');

        return $this->emailedLink();
    }

    private function emailedLink(): string
    {
        $messages = self::getMailerMessages();
        $email = end($messages);
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', self::EMAIL);
        self::assertStringContainsString($this->company->getName(), (string) $email->getSubject());
        self::assertSame(1, preg_match('#https?://[^/"]+(/invitation/[A-Za-z0-9_.-]+)#', (string) $email->getHtmlBody(), $matches));

        return $matches[1];
    }

    private function signUp(KernelBrowser $client, string $link, bool $acceptTerms = true): void
    {
        $client->getCookieJar()->clear();
        $crawler = $client->request(Request::METHOD_GET, $link);
        self::assertResponseIsSuccessful();

        $client->submit($crawler->filter('form')->form([
            'invitation_registration[firstName]' => 'Ann',
            'invitation_registration[lastName]' => 'Smith',
            'invitation_registration[password][first]' => 'Sup3rStr0ngP@ssw0rd',
            'invitation_registration[password][second]' => 'Sup3rStr0ngP@ssw0rd',
            ...($acceptTerms ? ['invitation_registration[acceptTerms]' => '1'] : []),
        ]));
    }

    /**
     * @return list<string>
     */
    private function rolesOf(User $user): array
    {
        return array_map(
            static fn (CompanyUser $membership): string => $membership->getRole(),
            self::getContainer()->get(EntityManagerInterface::class)->getRepository(CompanyUser::class)->findBy(['user' => $user->getId()]),
        );
    }
}
