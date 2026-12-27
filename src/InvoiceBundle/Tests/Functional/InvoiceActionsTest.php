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

use PHPUnit\Framework\Attributes\DataProvider;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\ClientBundle\Test\Factory\ContactFactory;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\InvoiceBundle\Entity\RecurringInvoice;
use SolidInvoice\InvoiceBundle\Enum\InvoiceStatus;
use SolidInvoice\InvoiceBundle\Enum\RecurringInvoiceStatus;
use SolidInvoice\InvoiceBundle\Test\Factory\InvoiceFactory;
use SolidInvoice\InvoiceBundle\Test\Factory\RecurringInvoiceFactory;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Workflow transitions and cloning change data, so they only run from the buttons on the
 * document's own page: a POST with that page's token.
 *
 * @see \SolidInvoice\InvoiceBundle\Action\Transition
 * @see \SolidInvoice\InvoiceBundle\Action\RecurringTransition
 * @see \SolidInvoice\InvoiceBundle\Action\CloneInvoice
 * @see \SolidInvoice\InvoiceBundle\Action\CloneRecurringInvoice
 */
final class InvoiceActionsTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private KernelBrowser $browser;

    protected function setUp(): void
    {
        parent::setUp();

        self::ensureKernelShutdown();
        $this->browser = self::createClient();
        self::getContainer()->get(CompanySelector::class)->switchCompany($this->company->getId());

        $user = UserFactory::createOne(['companies' => [$this->company]]);
        self::assertInstanceOf(User::class, $user);
        $this->browser->loginUser($user);
    }

    #[DataProvider('invoiceActionProvider')]
    public function testInvoiceActionNeedsAPost(string $path): void
    {
        $invoice = $this->createInvoice(InvoiceStatus::Pending);

        $this->browser->request(Request::METHOD_GET, sprintf($path, $invoice->getId()));

        self::assertSame([InvoiceStatus::Pending], $this->invoiceStatuses());
        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    #[DataProvider('invoiceActionProvider')]
    public function testInvoiceActionNeedsAValidToken(string $path): void
    {
        $invoice = $this->createInvoice(InvoiceStatus::Pending);

        $this->browser->request(Request::METHOD_POST, sprintf($path, $invoice->getId()), ['_token' => 'wrong']);

        self::assertResponseRedirects('/invoices/view/' . $invoice->getId());
        self::assertSame([InvoiceStatus::Pending], $this->invoiceStatuses());

        $this->browser->followRedirect();
        self::assertSelectorTextContains('body', 'Invalid CSRF token');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invoiceActionProvider(): iterable
    {
        yield 'cancel' => ['/invoices/action/cancel/%s'];
        yield 'pay' => ['/invoices/action/pay/%s'];
        yield 'clone' => ['/invoices/clone/%s'];
    }

    #[DataProvider('invoiceButtonProvider')]
    public function testInvoiceButtonAppliesTheTransition(InvoiceStatus $from, string $action, InvoiceStatus $to): void
    {
        $invoice = $this->createInvoice($from);

        $this->press('/invoices/view/' . $invoice->getId(), '/invoices/action/' . $action . '/' . $invoice->getId());

        self::assertResponseRedirects($to === InvoiceStatus::Archived ? '/invoices/' : '/invoices/view/' . $invoice->getId());
        self::assertSame([$to], $this->invoiceStatuses());
    }

    /**
     * @return iterable<string, array{InvoiceStatus, string, InvoiceStatus}>
     */
    public static function invoiceButtonProvider(): iterable
    {
        yield 'publish' => [InvoiceStatus::Draft, 'accept', InvoiceStatus::Pending];
        yield 'cancel' => [InvoiceStatus::Pending, 'cancel', InvoiceStatus::Cancelled];
        yield 'reopen' => [InvoiceStatus::Cancelled, 'reopen', InvoiceStatus::Draft];
        yield 'archive' => [InvoiceStatus::Paid, 'archive', InvoiceStatus::Archived];
    }

    public function testInvoiceCloneButton(): void
    {
        $invoice = $this->createInvoice(InvoiceStatus::Pending);

        $this->press('/invoices/view/' . $invoice->getId(), '/invoices/clone/' . $invoice->getId());

        self::assertResponseRedirects();
        self::assertCount(2, $this->invoiceStatuses());
    }

    #[DataProvider('recurringActionProvider')]
    public function testRecurringInvoiceActionNeedsAPost(string $path): void
    {
        $invoice = $this->createRecurringInvoice(RecurringInvoiceStatus::Active);

        $this->browser->request(Request::METHOD_GET, sprintf($path, $invoice->getId()));

        self::assertSame([RecurringInvoiceStatus::Active], $this->recurringInvoiceStatuses());
        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    #[DataProvider('recurringActionProvider')]
    public function testRecurringInvoiceActionNeedsAValidToken(string $path): void
    {
        $invoice = $this->createRecurringInvoice(RecurringInvoiceStatus::Active);

        $this->browser->request(Request::METHOD_POST, sprintf($path, $invoice->getId()), ['_token' => 'wrong']);

        self::assertResponseRedirects('/invoices/recurring/view/' . $invoice->getId());
        self::assertSame([RecurringInvoiceStatus::Active], $this->recurringInvoiceStatuses());

        $this->browser->followRedirect();
        self::assertSelectorTextContains('body', 'Invalid CSRF token');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function recurringActionProvider(): iterable
    {
        yield 'cancel' => ['/invoices/recurring-action/cancel/%s'];
        yield 'clone' => ['/invoices/clone-recurring/%s'];
    }

    #[DataProvider('recurringButtonProvider')]
    public function testRecurringInvoiceButtonAppliesTheTransition(RecurringInvoiceStatus $from, string $action, RecurringInvoiceStatus $to): void
    {
        $invoice = $this->createRecurringInvoice($from);

        $this->press('/invoices/recurring/view/' . $invoice->getId(), '/invoices/recurring-action/' . $action . '/' . $invoice->getId());

        self::assertResponseRedirects('/invoices/recurring/view/' . $invoice->getId());
        self::assertSame([$to], $this->recurringInvoiceStatuses());
    }

    /**
     * @return iterable<string, array{RecurringInvoiceStatus, string, RecurringInvoiceStatus}>
     */
    public static function recurringButtonProvider(): iterable
    {
        yield 'activate' => [RecurringInvoiceStatus::Draft, 'activate', RecurringInvoiceStatus::Active];
        yield 'pause' => [RecurringInvoiceStatus::Active, 'pause', RecurringInvoiceStatus::Paused];
        yield 'resume' => [RecurringInvoiceStatus::Paused, 'resume', RecurringInvoiceStatus::Active];
        yield 'cancel' => [RecurringInvoiceStatus::Active, 'cancel', RecurringInvoiceStatus::Cancelled];
        yield 'archive' => [RecurringInvoiceStatus::Cancelled, 'archive', RecurringInvoiceStatus::Archived];
    }

    /**
     * Opens the page and submits a button that posts to the given action.
     */
    private function press(string $page, string $action): void
    {
        $crawler = $this->browser->request(Request::METHOD_GET, $page);
        self::assertResponseIsSuccessful();

        $buttons = $crawler->filter(sprintf('button[formaction="%s"]', $action));
        self::assertGreaterThan(0, $buttons->count());

        $form = $buttons->first()->form();
        self::assertSame(Request::METHOD_POST, $form->getMethod());

        $this->browser->submit($form);
    }

    private function createInvoice(InvoiceStatus $status): Invoice
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'USD']);

        return InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => $status,
            'users' => [ContactFactory::createOne(['client' => $client, 'company' => $this->company])],
        ]);
    }

    private function createRecurringInvoice(RecurringInvoiceStatus $status): RecurringInvoice
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'USD']);

        return RecurringInvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => $status,
        ]);
    }

    /**
     * @return list<InvoiceStatus>
     */
    private function invoiceStatuses(): array
    {
        return array_map(
            InvoiceStatus::from(...),
            self::getContainer()->get('doctrine')->getConnection()->fetchFirstColumn('SELECT status FROM invoices'),
        );
    }

    /**
     * @return list<RecurringInvoiceStatus>
     */
    private function recurringInvoiceStatuses(): array
    {
        return array_map(
            RecurringInvoiceStatus::from(...),
            self::getContainer()->get('doctrine')->getConnection()->fetchFirstColumn('SELECT status FROM recurring_invoices'),
        );
    }
}
