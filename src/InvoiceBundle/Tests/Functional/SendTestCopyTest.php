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

namespace SolidInvoice\InvoiceBundle\Tests\Functional;

use Override;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\ClientBundle\Test\Factory\ContactFactory;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\InvoiceBundle\Enum\InvoiceStatus;
use SolidInvoice\InvoiceBundle\Test\Factory\InvoiceFactory;
use SolidInvoice\MailerBundle\Factory\MailerConfigFactory;
use SolidInvoice\SettingsBundle\SystemConfig;
use SolidInvoice\Test\EmailVerificationKernel;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\Event\MessageEvent;
use Zenstruck\Mailer\Test\InteractsWithMailer;

/**
 * "Email me a test copy" for an unverified user: it reaches only their own inbox, and its link
 * verifies them and brings them back to the invoice with Send enabled.
 */
#[Group('functional')]
final class SendTestCopyTest extends WebTestCase
{
    use EnsureApplicationInstalled;
    use InteractsWithMailer;

    private KernelBrowser $browser;

    private User $user;

    private Invoice $invoice;

    #[Override]
    protected static function getKernelClass(): string
    {
        return EmailVerificationKernel::class;
    }

    public function testTheTestCopyGoesOnlyToTheUser(): void
    {
        $this->sendTestCopy();

        $this->mailer()->assertSentEmailCount(1);
        $email = $this->mailer()->sentEmails()->first();
        $email->assertTo('owner@example.com')->assertHasFile('invoice_' . $this->invoice->getInvoiceId() . '.pdf');
        self::assertCount(1, $email->inner()->getTo());
        self::assertSame([], $email->inner()->getCc());
        self::assertSame([], $email->inner()->getBcc());

        $invoice = self::getContainer()->get('doctrine')->getRepository(Invoice::class)->find($this->invoice->getId());
        self::assertSame(InvoiceStatus::Draft, $invoice?->getStatus(), 'A test copy must not publish the invoice.');
    }

    /**
     * Its link proves the address, and the user can change the mail server of their company.
     */
    public function testTheTestCopyNeverUsesTheMailServerOfTheCompany(): void
    {
        $this->sendTestCopy();
        $settings = self::getContainer()->get(SystemConfig::class);
        $settings->set('email/from_address', 'accounts@acmeplumbing.co.za');
        // Nothing listens here, so a message that is sent to it fails.
        $settings->set(MailerConfigFactory::CONFIG_KEY, '{"provider":"SMTP","config":{"host":"127.0.0.1","port":1}}');

        $this->submitTestCopy();

        $sent = array_filter(self::getMailerEvents(), static fn (MessageEvent $event): bool => ! $event->isQueued());
        $last = array_last($sent);
        self::assertSame('null://', $last?->getTransport());
        self::assertEmailHeaderSame($last->getMessage(), 'From', 'SolidInvoice <no-reply@solidinvoice.co>');
    }

    public function testTheTestCopyShowsTheClientNameAsText(): void
    {
        $this->sendTestCopy('<b id="client-name">Smith</b>');

        $html = (string) $this->mailer()->sentEmails()->first()->inner()->getHtmlBody();

        self::assertStringContainsString('&lt;b id=', $html);
        self::assertStringNotContainsString('<b id=', $html);
    }

    public function testTheFourthTestCopyIsRefused(): void
    {
        $this->sendTestCopy();
        $this->submitTestCopy();
        $this->submitTestCopy();
        $this->mailer()->assertSentEmailCount(3);

        $this->submitTestCopy();

        $this->mailer()->assertSentEmailCount(3);
        $this->browser->followRedirect();
        self::assertSelectorTextContains('body', (string) self::getContainer()->get('translator')->trans('invoice.test_copy.too_many'));
    }

    public function testTheLinkInTheTestCopyVerifiesTheUserAndReturnsToTheInvoice(): void
    {
        $this->sendTestCopy();

        self::assertSame(1, preg_match('#href="(http://localhost/verify\?[^"]+)"#', (string) $this->mailer()->sentEmails()->first()->inner()->getHtmlBody(), $match));

        $this->browser->request(Request::METHOD_GET, html_entity_decode($match[1]));
        $this->browser->followRedirects();

        $crawler = $this->browser->followRedirect();

        self::assertTrue(self::getContainer()->get('doctrine')->getRepository(User::class)->find($this->user->getId())?->isVerified());
        self::assertSame('/invoices/view/' . $this->invoice->getId(), $this->browser->getRequest()->getPathInfo());
        self::assertCount(1, $crawler->filter('form[action="/invoices/action/send/' . $this->invoice->getId() . '"] button.btn-hero:not([disabled])'));
    }

    private function sendTestCopy(string $clientName = 'Client'): void
    {
        self::ensureKernelShutdown();
        $this->browser = self::createClient();
        $this->browser->disableReboot();
        // The limiters keep state in the cache pool, which outlives a test; a fresh IP keeps runs independent.
        $this->browser->setServerParameter('REMOTE_ADDR', '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(1, 254));

        $this->user = UserFactory::createOne(['companies' => [$this->company], 'email' => 'owner@example.com', 'verified' => false]);
        $this->browser->loginUser($this->user);
        self::getContainer()->get(CompanySelector::class)->switchCompany($this->company->getId());

        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'USD', 'name' => $clientName]);
        $this->invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => InvoiceStatus::Draft,
            'users' => [ContactFactory::createOne(['client' => $client, 'company' => $this->company, 'email' => 'client@example.com'])],
        ]);

        // Creating an unverified user emails it a link; only the test copy counts.
        $this->mailer()->reset();

        $this->submitTestCopy();
    }

    private function submitTestCopy(): void
    {
        $crawler = $this->browser->request(Request::METHOD_GET, '/invoices/view/' . $this->invoice->getId());
        $this->browser->submit($crawler->filter('form[action="/invoices/action/send-test-copy/' . $this->invoice->getId() . '"]')->form());

        self::assertResponseRedirects('/invoices/view/' . $this->invoice->getId());
    }
}
