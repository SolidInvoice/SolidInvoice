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

namespace SolidInvoice\MailerBundle\Tests\Functional;

use const JSON_THROW_ON_ERROR;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Group;
use Scheb\TwoFactorBundle\Mailer\AuthCodeMailerInterface;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\MailerBundle\Factory\MailerConfigFactory;
use SolidInvoice\SettingsBundle\SystemConfig;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use function array_filter;
use function array_map;
use function array_values;
use function json_encode;

/**
 * Every member can choose the company's mail server, so nothing that opens someone's account may go through it.
 */
#[Group('functional')]
final class AccountMailTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    // Nothing listens here, so a message that is sent to it fails.
    private const string COMPANY_SERVER = 'smtp://127.0.0.1:1';

    private const string INSTANCE_SERVER = 'smtp://127.0.0.1:2';

    private KernelBrowser $browser;

    /**
     * @var array{?string, ?string}|null
     */
    private ?array $instanceServer = null;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->browser = self::createClient();
        $this->browser->disableReboot();

        self::getContainer()->get(CompanySelector::class)->switchCompany($this->company->getId());
        self::getContainer()->get(SystemConfig::class)->set(MailerConfigFactory::CONFIG_KEY, json_encode([
            'provider' => 'SMTP',
            'config' => ['host' => '127.0.0.1', 'port' => 1],
        ], JSON_THROW_ON_ERROR));
    }

    public function testThePasswordResetLinkOfAColleague(): void
    {
        $company = self::getContainer()->get(EntityManagerInterface::class)->find(Company::class, $this->company->getId());
        $member = UserFactory::createOne(['companies' => [$company]]);
        $colleague = UserFactory::createOne(['companies' => [$company], 'email' => 'colleague@acmeplumbing.co.za', 'enabled' => true]);

        $this->browser->loginUser($member);
        self::getContainer()->get(CompanySelector::class)->reset();

        // Puts the company in the session.
        $this->browser->request(Request::METHOD_GET, '/profile');
        self::assertResponseIsSuccessful();

        $crawler = $this->browser->request(Request::METHOD_GET, '/reset-password');
        $this->browser->submit($crawler->filter('form[name="reset_password_request"]')->form([
            'reset_password_request[email]' => $colleague->getEmail(),
        ]));

        self::assertResponseRedirects('/reset-password/check-email');
        $this->assertSentThroughTheInstanceServer();
        self::assertEmailAddressContains(self::getMailerMessage() ?? self::fail(), 'To', 'colleague@acmeplumbing.co.za');
    }

    public function testTheTwoFactorCode(): void
    {
        $user = new User()->setEmail('me@acmeplumbing.co.za');
        $user->setEmailAuthCode('123456');

        $mailer = self::getContainer()->get('scheb_two_factor.security.email.auth_code_mailer');
        self::assertInstanceOf(AuthCodeMailerInterface::class, $mailer);
        $mailer->sendAuthCode($user);

        $this->assertSentThroughTheInstanceServer();
        self::assertEquals($this->company->getId(), self::getContainer()->get(CompanySelector::class)->getCompany());
    }

    public function testOtherMailKeepsUsingTheCompanyServer(): void
    {
        try {
            self::getContainer()->get(MailerInterface::class)->send(new Email()->to('client@acmeplumbing.co.za')->subject('Invoice')->text('Invoice'));
            self::fail('The message did not go to the server of the company.');
        } catch (TransportExceptionInterface) {
        }

        self::assertSame([self::COMPANY_SERVER], $this->servers());
    }

    public function testAnInvitationUsesTheInstanceServerAndKeepsTheLookOfTheCompany(): void
    {
        $this->invite(self::INSTANCE_SERVER);

        self::assertSame([self::INSTANCE_SERVER], $this->servers());
        $message = $this->lastMessage();
        self::assertEmailHeaderSame($message, 'From', 'SolidInvoice <no-reply@solidinvoice.co>');
        self::assertEmailHtmlBodyContains($message, 'Acme Plumbing Header');
    }

    public function testAnInvitationUsesTheCompanyServerWhenTheInstanceHasNone(): void
    {
        $this->invite('null://null');

        self::assertSame([self::COMPANY_SERVER], $this->servers());
    }

    private function invite(string $instanceServer): void
    {
        $this->instanceServer = [$_ENV['SOLIDINVOICE_MAILER_DSN'] ?? null, $_SERVER['SOLIDINVOICE_MAILER_DSN'] ?? null];
        $_ENV['SOLIDINVOICE_MAILER_DSN'] = $_SERVER['SOLIDINVOICE_MAILER_DSN'] = $instanceServer;

        self::getContainer()->get(SystemConfig::class)->set('system/company/company_name', 'Acme Plumbing Header');
        self::ensureKernelShutdown();
        $browser = self::createClient();
        $browser->disableReboot();

        $company = self::getContainer()->get(EntityManagerInterface::class)->find(Company::class, $this->company->getId());
        $browser->loginUser(UserFactory::createOne(['companies' => [$company]]));
        $crawler = $browser->request(Request::METHOD_GET, '/users/invite');
        $browser->submit($crawler->filter('form[action$="/tenant/invitations"]')->form(['email' => 'invited@acmeplumbing.co.za']));
    }

    #[After]
    public function restoreInstanceServer(): void
    {
        if ($this->instanceServer === null) {
            return;
        }

        [$env, $server] = $this->instanceServer;
        unset($_ENV['SOLIDINVOICE_MAILER_DSN'], $_SERVER['SOLIDINVOICE_MAILER_DSN']);

        if ($env !== null) {
            $_ENV['SOLIDINVOICE_MAILER_DSN'] = $env;
        }

        if ($server !== null) {
            $_SERVER['SOLIDINVOICE_MAILER_DSN'] = $server;
        }
    }

    private function lastMessage(): RawMessage
    {
        return array_last(self::getMailerEvents())?->getMessage() ?? self::fail('No email was sent.');
    }

    private function assertSentThroughTheInstanceServer(): void
    {
        self::assertSame(['null://'], $this->servers());
        self::assertEmailHeaderSame(self::getMailerMessage() ?? self::fail(), 'From', 'SolidInvoice <no-reply@solidinvoice.co>');
    }

    /**
     * @return list<string>
     */
    private function servers(): array
    {
        $sent = array_filter(self::getMailerEvents(), static fn (MessageEvent $event): bool => ! $event->isQueued());

        return array_values(array_map(static fn (MessageEvent $event): string => $event->getTransport(), $sent));
    }
}
