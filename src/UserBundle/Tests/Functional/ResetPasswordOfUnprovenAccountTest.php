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

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\NotificationBundle\Entity\TransportSetting;
use SolidInvoice\UserBundle\Entity\ApiToken;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Enum\SignupMethod;
use SolidInvoice\UserBundle\Registration\UserRegistrar;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * A reset link proves who owns the address. When nobody had proven that before, someone else may have
 * registered the account, so what they set up must not open it afterwards.
 */
final class ResetPasswordOfUnprovenAccountTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    /**
     * @return iterable<string, array{bool}>
     */
    public static function accounts(): iterable
    {
        yield 'address never proven' => [false];
        yield 'address proven' => [true];
    }

    #[DataProvider('accounts')]
    public function testOnlyAProvenAccountKeepsItsOtherWaysIn(bool $verified): void
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $user = self::getContainer()->get(UserRegistrar::class)->register('owner@solidinvoice.co', 'chosen-at-registration', SignupMethod::Registration);
        $user->setVerified($verified)->setGoogleId('google-id')->setMobile('+27820000000')->setTotpSecret('SECRET');

        $company = $em->find(Company::class, $this->company->getId());
        $this->inCompany($company, static function () use ($em, $user, $company): void {
            $token = new ApiToken()->setName('Token')->setToken('token')->setUser($user);
            $token->setCompany($company);

            $channel = new TransportSetting()->setName('Chat')->setTransport('slack')->setSettings([])->setUser($user);
            $channel->setCompany($company);

            $em->persist($token);
            $em->persist($channel);
            $em->flush();
        });

        $link = self::getContainer()->get(ResetPasswordHelperInterface::class)->generateResetToken($user)->getToken();

        $client->request('GET', '/reset-password/reset/' . $link);
        $crawler = $client->followRedirect();
        $form = $crawler->filter('form')->form();

        foreach ($crawler->filter('form input[type=password]')->extract(['name']) as $field) {
            $form[$field] = 'N3w-long-password!42';
        }

        $client->submit($form);
        self::assertResponseRedirects('/login');

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        $user = $em->getRepository(User::class)->findOneBy(['email' => 'owner@solidinvoice.co']);

        self::assertTrue($user->isVerified());
        self::assertTrue(self::getContainer()->get('security.user_password_hasher')->isPasswordValid($user, 'N3w-long-password!42'));
        // A reset link must not switch off two-factor authentication.
        self::assertTrue($user->is2FaEnabled());

        $kept = $verified ? 1 : 0;
        $this->inCompany($em->find(Company::class, $this->company->getId()), static fn () => self::assertSame(
            [$kept, $kept, $verified ? 'google-id' : null, $verified ? '+27820000000' : null],
            [$em->getRepository(ApiToken::class)->count([]), $em->getRepository(TransportSetting::class)->count([]), $user->getGoogleId(), $user->getMobile()],
        ));
    }
}
