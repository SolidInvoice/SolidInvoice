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

namespace SolidInvoice\CoreBundle\Tests\Functional;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\ApiBundle\ApiTokenManager;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Test\Factory\CompanyFactory;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * A company's custom domain, and a company remembered in the session, only ever open that company
 * to its own members.
 */
#[CoversNothing]
#[Group('functional')]
final class CustomDomainAccessTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private const string APP_HOST = 'app.solidinvoice.test';

    private const string OTHER_HOST = 'billing.other.test';

    private const string PASSWORD = 'correct-horse-battery';

    private KernelBrowser $browser;

    private Company $other;

    /**
     * @var array{array<string, mixed>, array<string, mixed>}
     */
    private array $environment;

    #[Before]
    public function setApplicationUrl(): void
    {
        $this->environment = [$_SERVER, $_ENV];
        $_SERVER['SOLIDINVOICE_APPLICATION_URL'] = $_ENV['SOLIDINVOICE_APPLICATION_URL'] = 'https://' . self::APP_HOST;
    }

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->browser = self::createClient();

        $this->other = CompanyFactory::createOne(['name' => 'Other Co', 'customDomain' => self::OTHER_HOST]);

        $this->inCompany($this->company, fn () => ClientFactory::createOne(['name' => 'Own Client', 'company' => $this->company]));
        $this->inCompany($this->other, fn () => ClientFactory::createOne(['name' => 'Other Client', 'company' => $this->other]));
    }

    protected function tearDown(): void
    {
        [$_SERVER, $_ENV] = $this->environment;

        parent::tearDown();
    }

    public function testAMemberUsesTheirCompanysDomain(): void
    {
        $this->browser->loginUser($this->user($this->other));

        self::assertStringContainsString('Other Client', $this->clientsPage(self::OTHER_HOST));
        self::assertResponseIsSuccessful();
    }

    public function testASignedInUserOfAnotherCompanyIsRefusedOnTheDomain(): void
    {
        $this->browser->loginUser($this->user($this->company));

        self::assertStringNotContainsString('Other Client', $this->clientsPage(self::OTHER_HOST));
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->browser->request('POST', '/clients/add', ['client' => ['name' => 'Written From Outside']], [], ['HTTP_HOST' => self::OTHER_HOST]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        // The refused domain is not remembered: the app's own host still shows the user's own company.
        $this->assertSeesOnlyTheirOwnClients();
        self::assertSame(0, (int) self::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM clients WHERE name = ?', ['Written From Outside']));
    }

    public function testVisitingTheDomainBeforeSigningInDoesNotCarryItsCompanyOver(): void
    {
        $this->user($this->company);

        $this->browser->request('GET', '/login', [], [], ['HTTP_HOST' => self::OTHER_HOST]);
        self::assertResponseIsSuccessful();

        $this->signIn();

        $this->assertSeesOnlyTheirOwnClients();
    }

    public function testACompanyInTheSessionThatTheUserIsNotAMemberOfIsForgotten(): void
    {
        $this->user($this->company);
        $this->signIn();
        $this->clientsPage(self::APP_HOST);

        $key = self::getContainer()->getParameter('solidworx_platform.multi_tenancy.session_key');
        self::assertIsString($key);

        $session = $this->browser->getRequest()->getSession();
        self::assertSame($this->company->getId()->toBase58(), $session->get($key));
        $session->set($key, $this->other->getId()->toBase58());
        $session->save();

        $this->assertSeesOnlyTheirOwnClients();
        self::assertSame($this->company->getId()->toBase58(), $this->browser->getRequest()->getSession()->get($key));
    }

    public function testSigningInOnTheDomainOfAnotherCompanyIsRefused(): void
    {
        $this->user($this->company);
        $this->signIn(self::OTHER_HOST);

        self::assertStringNotContainsString('Other Client', $this->clientsPage(self::OTHER_HOST));
        self::assertResponseRedirects();
    }

    public function testAnApiTokenOnlyWorksOnItsOwnCompanysDomain(): void
    {
        $own = $this->apiToken($this->company);
        $others = $this->apiToken($this->other);

        self::assertStringContainsString('Other Client', $this->api($others, self::OTHER_HOST));
        self::assertResponseIsSuccessful();

        self::assertStringNotContainsString('Other Client', $this->api($own, self::OTHER_HOST));
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $own = $this->api($own, self::APP_HOST);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Own Client', $own);
        self::assertStringNotContainsString('Other Client', $own);
    }

    private function assertSeesOnlyTheirOwnClients(): void
    {
        $page = $this->clientsPage(self::APP_HOST);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Own Client', $page);
        self::assertStringNotContainsString('Other Client', $page);
    }

    private function clientsPage(string $host): string
    {
        $this->browser->request('GET', '/clients/', [], [], ['HTTP_HOST' => $host]);

        return (string) $this->browser->getResponse()->getContent();
    }

    private function signIn(string $host = self::APP_HOST): void
    {
        $crawler = $this->browser->request('GET', '/login', [], [], ['HTTP_HOST' => $host]);

        $this->browser->submit($crawler->filter('form')->form([
            '_username' => 'member@solidinvoice.co',
            '_password' => self::PASSWORD,
        ]), [], ['HTTP_HOST' => $host]);
        self::assertResponseRedirects();
    }

    private function api(string $token, string $host): string
    {
        $this->browser->request('GET', '/api/clients', [], [], [
            'HTTP_HOST' => $host,
            'HTTP_X_API_TOKEN' => $token,
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);

        return (string) $this->browser->getResponse()->getContent();
    }

    private function apiToken(Company $company): string
    {
        $user = UserFactory::createOne(['companies' => [$company]]);

        return $this->inCompany($company, static fn (): string => self::getContainer()->get(ApiTokenManager::class)->create($user, 'Token')->plaintext);
    }

    private function user(Company $company): User
    {
        return UserFactory::createOne([
            'email' => 'member@solidinvoice.co',
            'password' => self::getContainer()->get('security.user_password_hasher')->hashPassword(new User(), self::PASSWORD),
            'companies' => [$company],
        ]);
    }
}
