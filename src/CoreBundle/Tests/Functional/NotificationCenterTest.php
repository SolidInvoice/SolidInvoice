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

use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Test\Factory\CompanyFactory;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\InvoiceBundle\Enum\InvoiceStatus;
use SolidInvoice\InvoiceBundle\Test\Factory\InvoiceFactory;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use SolidWorx\Platform\NotificationBundle\Entity\Dismissal;
use SolidWorx\Platform\NotificationBundle\Entity\Notification;
use SolidWorx\Platform\NotificationBundle\Enum\Audience;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\Enum\Source;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The notifications are inserted the way the hosted console does it: a row in platform_notification with
 * source "app", the company as tenant and no remote or recipient id.
 */
#[Group('functional')]
final class NotificationCenterTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private const string ALPHA_TITLE = 'Alpha maintenance tonight';

    private const string BETA_TITLE = 'Beta has a new feature';

    private KernelBrowser $client;

    private Company $beta;

    private User $alice;

    private User $alex;

    private User $bob;

    private Notification $forAlpha;

    private Notification $forBeta;

    private function seed(): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient();

        $this->beta = CompanyFactory::createOne(['name' => 'Beta Inc']);
        $this->alice = UserFactory::createOne(['email' => 'alice@alpha.test', 'companies' => [$this->company]]);
        $this->alex = UserFactory::createOne(['email' => 'alex@alpha.test', 'companies' => [$this->company]]);
        $this->bob = UserFactory::createOne(['email' => 'bob@beta.test', 'companies' => [$this->beta]]);

        $this->forAlpha = $this->consoleRow($this->company, Level::Urgent, self::ALPHA_TITLE);
        $this->forBeta = $this->consoleRow($this->beta, Level::Notice, self::BETA_TITLE);
    }

    public function testAConsoleRowIsShownOnlyToItsCompany(): void
    {
        $this->seed();
        $this->client->loginUser($this->alice);
        $this->client->request(Request::METHOD_GET, '/dashboard');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('header.navbar [data-notification-target="unread"]', '1 unread notifications');
        // The urgent one is the banner and in the bell; the other company's notice is nowhere.
        self::assertSelectorTextContains('.page-body', self::ALPHA_TITLE);
        self::assertStringContainsString(self::ALPHA_TITLE, $this->html());
        self::assertStringNotContainsString(self::BETA_TITLE, $this->html());
        self::assertSelectorNotExists('.toast-container');

        $this->client->request(Request::METHOD_GET, '/notifications');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString(self::ALPHA_TITLE, $this->html());
        self::assertStringNotContainsString(self::BETA_TITLE, $this->html());
        self::assertStringContainsString((string) $this->company->getId(), $this->html(), 'The Support ID is the company.');

        $this->client->loginUser($this->bob);
        $this->client->request(Request::METHOD_GET, '/dashboard');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.toast-container');
        self::assertStringContainsString(self::BETA_TITLE, $this->html());
        self::assertStringNotContainsString(self::ALPHA_TITLE, $this->html());

        $this->client->request(Request::METHOD_GET, '/notifications');
        self::assertStringNotContainsString(self::ALPHA_TITLE, $this->html());
    }

    public function testAnotherCompanysNotificationCannotBeDismissed(): void
    {
        $this->seed();
        $this->client->loginUser($this->alice);
        $token = $this->dismissToken($this->forAlpha);

        $this->client->request(Request::METHOD_POST, $this->dismissUrl($this->forBeta), ['_token' => $token]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(0, $this->dismissals($this->forBeta));
    }

    public function testDismissingIsPerUserAndKeepsTheHistory(): void
    {
        $this->seed();
        $this->client->loginUser($this->alice);
        $token = $this->dismissToken($this->forAlpha);

        $this->client->request(Request::METHOD_POST, $this->dismissUrl($this->forAlpha), ['_token' => $token], server: ['HTTP_REFERER' => '/dashboard']);
        self::assertResponseRedirects('/dashboard');

        $this->client->request(Request::METHOD_GET, '/dashboard');
        self::assertStringNotContainsString(self::ALPHA_TITLE, $this->html());
        self::assertSelectorNotExists('[data-notification-target="badge"]');

        $this->client->request(Request::METHOD_GET, '/notifications');
        self::assertStringContainsString(self::ALPHA_TITLE, $this->html());

        $this->client->loginUser($this->alex);
        $this->client->request(Request::METHOD_GET, '/dashboard');
        self::assertStringContainsString(self::ALPHA_TITLE, $this->html(), 'Another user of the company still sees it.');
    }

    public function testDismissingWithJavaScriptReturnsNoContent(): void
    {
        $this->seed();
        $this->client->loginUser($this->alice);
        $token = $this->dismissToken($this->forAlpha);

        $this->client->xmlHttpRequest(Request::METHOD_POST, $this->dismissUrl($this->forAlpha), ['_token' => $token]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(1, $this->dismissals($this->forAlpha));
    }

    public function testDismissingNeedsAValidCsrfToken(): void
    {
        $this->seed();
        $this->client->loginUser($this->alice);

        $this->client->request(Request::METHOD_POST, $this->dismissUrl($this->forAlpha), ['_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->dismissals($this->forAlpha));
    }

    public function testNothingRendersOnTheLoginPage(): void
    {
        $this->seed();
        $this->client->request(Request::METHOD_GET, '/login');

        self::assertResponseIsSuccessful();
        $this->assertNoNotificationMarkup();
    }

    public function testNothingRendersOnTheNoNavLayoutForASignedInUser(): void
    {
        $this->seed();
        // Two companies, so /tenant/select renders instead of redirecting.
        $alice = UserFactory::createOne(['email' => 'alice2@alpha.test', 'companies' => [$this->company, $this->beta]]);
        $this->client->loginUser($alice);

        $this->client->request(Request::METHOD_GET, '/tenant/select');

        self::assertResponseIsSuccessful();
        $this->assertNoNotificationMarkup();
    }

    // A signed-in user is redirected to the invoice inside the app, so the portal is only ever seen signed out.
    public function testNothingRendersOnTheClientPortal(): void
    {
        $this->seed();
        $invoice = $this->inCompany($this->company, fn (): Invoice => InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => ClientFactory::createOne(['company' => $this->company]),
            'status' => InvoiceStatus::Pending,
        ]));

        $this->client->request(Request::METHOD_GET, '/view/invoice/' . $invoice->getUuid() . '.html');

        self::assertResponseIsSuccessful();
        $this->assertNoNotificationMarkup();
    }

    private function consoleRow(Company $company, Level $level, string $title): Notification
    {
        $notification = new Notification(
            source: Source::App,
            level: $level,
            audience: Audience::All,
            title: $title,
            body: 'Body',
            publishedAt: CarbonImmutable::now(),
            tenantId: $company->getId(),
            // After the users joined: the bell only shows what arrived after a user's ULID time.
            createdAt: CarbonImmutable::now()->addMinute(),
        );

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($notification);
        $em->flush();

        return $notification;
    }

    private function dismissToken(Notification $notification): string
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/dashboard');

        return (string) $crawler->filter('form[action="' . $this->dismissUrl($notification) . '"] input[name="_token"]')->first()->attr('value');
    }

    private function dismissUrl(Notification $notification): string
    {
        return '/notifications/' . $notification->getId() . '/dismiss';
    }

    private function dismissals(Notification $notification): int
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getRepository(Dismissal::class)->count(['notification' => $notification->getId()]);
    }

    private function html(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    private function assertNoNotificationMarkup(): void
    {
        self::assertSelectorNotExists('[data-controller="notification"]');
        self::assertStringNotContainsString(self::ALPHA_TITLE, $this->html());
    }
}
