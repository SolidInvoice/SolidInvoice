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

namespace SolidInvoice\PaymentBundle\Tests\Functional;

use Brick\Math\BigInteger;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\ClientBundle\Entity\Client;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\ClientBundle\Test\Factory\ContactFactory;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\CoreBundle\Entity\Discount;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\InvoiceBundle\Entity\Line;
use SolidInvoice\InvoiceBundle\Enum\InvoiceStatus;
use SolidInvoice\InvoiceBundle\Event\InvoiceEvent;
use SolidInvoice\InvoiceBundle\Listener\InvoiceCancelListener;
use SolidInvoice\InvoiceBundle\Test\Factory\InvoiceFactory;
use SolidInvoice\PaymentBundle\Entity\Payment;
use SolidInvoice\PaymentBundle\Entity\PaymentMethod;
use SolidInvoice\PaymentBundle\Enum\PaymentStatus;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Client credit is held in the client's current currency, while an issued invoice keeps the currency
 * it was issued in. Amounts may only move between the two when those are the same.
 */
#[Group('functional')]
final class ClientCreditCurrencyTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private KernelBrowser $browser;

    protected function setUp(): void
    {
        parent::setUp();

        self::ensureKernelShutdown();
        $this->browser = self::createClient();
        $this->browser->disableReboot();
        $this->browser->loginUser(UserFactory::createOne(['companies' => [$this->company]]));
        self::getContainer()->get(CompanySelector::class)->switchCompany($this->company->getId());
    }

    public function testThePaymentPageOffersCreditInTheInvoiceCurrency(): void
    {
        $invoice = $this->createInvoice('USD');

        $crawler = $this->browser->request(Request::METHOD_GET, '/payments/create/' . $invoice->getUuid());

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.payment-method-badge-credit'));
        self::assertSelectorTextNotContains('body', 'credit cannot be used for this invoice');
    }

    public function testThePaymentPageDoesNotOfferCreditInAnotherCurrency(): void
    {
        $invoice = $this->createInvoice('EUR');

        $crawler = $this->browser->request(Request::METHOD_GET, '/payments/create/' . $invoice->getUuid());

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter('.payment-method-card')->count());
        self::assertCount(0, $crawler->filter('.payment-method-badge-credit'));
        self::assertSelectorTextContains('body', 'Client credit is in USD and this invoice is in EUR, so credit cannot be used for this invoice.');
    }

    /**
     * The page was opened before the client's currency changed, so it still offers credit.
     */
    public function testCreditInAnotherCurrencyIsRejectedWhenSubmitted(): void
    {
        $invoice = $this->createInvoice('USD');
        $crawler = $this->browser->request(Request::METHOD_GET, '/payments/create/' . $invoice->getUuid());
        $form = $crawler->filter('form[name="payment"]')->form();

        $invoice = $this->reload($invoice);
        $this->client($invoice)->setCurrencyCode('EUR');
        $credit = $this->entityManager()->getRepository(PaymentMethod::class)->findOneBy(['gatewayName' => 'credit']);
        self::assertInstanceOf(PaymentMethod::class, $credit);
        $this->entityManager()->flush();
        $this->entityManager()->clear();

        $values = $form->getPhpValues();
        $values['payment']['payment_method'] = (string) $credit->getId();
        $values['payment']['amount'] = '1000.00';
        unset($values['payment']['capture_online']);
        $this->browser->request(Request::METHOD_POST, '/payments/create/' . $invoice->getUuid(), $values);

        $invoice = $this->reload($invoice);
        self::assertSame(InvoiceStatus::Pending, $invoice->getStatus());
        self::assertCount(0, $invoice->getPayments());
        self::assertTrue(BigInteger::of(100000)->isEqualTo($this->client($invoice)->getCredit()->getValue()));
    }

    /**
     * @return iterable<string, array{string, int, ?string}>
     */
    public static function overpaidInvoiceProvider(): iterable
    {
        yield 'same currency' => ['USD', 120000, null];
        yield 'another currency' => ['EUR', 100000, '€200.00 was paid on top of the invoice total. Client credit is in USD, so the extra amount was not added to it.'];
    }

    #[DataProvider('overpaidInvoiceProvider')]
    public function testAnOverpaymentIsCreditedOrTheUserIsToldThatItWasNot(string $currency, int $credit, ?string $message): void
    {
        $invoice = $this->createInvoice($currency);
        $cash = $this->entityManager()->getRepository(PaymentMethod::class)->findOneBy(['gatewayName' => 'cash']);
        self::assertInstanceOf(PaymentMethod::class, $cash);

        $crawler = $this->browser->request(Request::METHOD_GET, '/payments/create/' . $invoice->getUuid());
        $values = $crawler->filter('form[name="payment"]')->form()->getPhpValues();
        $values['payment']['payment_method'] = (string) $cash->getId();
        $values['payment']['amount'] = '1200.00';
        unset($values['payment']['capture_online']);

        $this->browser->followRedirects();
        $this->browser->request(Request::METHOD_POST, '/payments/create/' . $invoice->getUuid(), $values);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Payment has been completed');

        if ($message === null) {
            self::assertSelectorTextNotContains('body', 'was paid on top of the invoice total');
        } else {
            self::assertSelectorTextContains('body', $message);
        }

        $invoice = $this->reload($invoice);
        self::assertSame(InvoiceStatus::Paid, $invoice->getStatus());
        self::assertTrue(BigInteger::of($credit)->isEqualTo($this->client($invoice)->getCredit()->getValue()));
    }

    /**
     * @return iterable<string, array{string, string, int, ?string}>
     */
    public static function fractionalTotalProvider(): iterable
    {
        yield 'paid exactly, same currency' => ['USD', '9.04', 100000, null];
        yield 'paid exactly, another currency' => ['EUR', '9.04', 100000, null];
        yield 'overpaid, same currency' => ['USD', '10.04', 100100, null];
        yield 'overpaid, another currency' => ['EUR', '10.04', 100000, '€1.00 was paid on top of the invoice total.'];
    }

    /**
     * 10% off 10.05 is 9.045, which is stored as 9.04.
     */
    #[DataProvider('fractionalTotalProvider')]
    public function testAnInvoiceWhoseDiscountLeavesAFractionOfACentCanBePaid(string $currency, string $amount, int $credit, ?string $message): void
    {
        $invoice = $this->createInvoice($currency, 1005, new Discount()->setType(Discount::TYPE_PERCENTAGE)->setValue(10));
        $cash = $this->entityManager()->getRepository(PaymentMethod::class)->findOneBy(['gatewayName' => 'cash']);
        self::assertInstanceOf(PaymentMethod::class, $cash);

        $crawler = $this->browser->request(Request::METHOD_GET, '/payments/create/' . $invoice->getUuid());
        $values = $crawler->filter('form[name="payment"]')->form()->getPhpValues();
        $values['payment']['payment_method'] = (string) $cash->getId();
        $values['payment']['amount'] = $amount;
        unset($values['payment']['capture_online']);

        $this->browser->followRedirects();
        $this->browser->request(Request::METHOD_POST, '/payments/create/' . $invoice->getUuid(), $values);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Payment has been completed');

        if ($message === null) {
            self::assertSelectorTextNotContains('body', 'was paid on top of the invoice total');
        } else {
            self::assertSelectorTextContains('body', $message);
        }

        $invoice = $this->reload($invoice);
        self::assertSame(InvoiceStatus::Paid, $invoice->getStatus());
        self::assertTrue(BigInteger::of($credit)->isEqualTo($this->client($invoice)->getCredit()->getValue()));
    }

    public function testAClientWhoOverpaysOnlineIsToldToContactTheSender(): void
    {
        $invoice = $this->createInvoice('EUR');
        $cash = $this->entityManager()->getRepository(PaymentMethod::class)->findOneBy(['gatewayName' => 'cash']);
        self::assertInstanceOf(PaymentMethod::class, $cash);
        $cash->setInternal(false);
        $this->entityManager()->flush();

        $this->browser->getCookieJar()->clear();
        $crawler = $this->browser->request(Request::METHOD_GET, '/payments/create/' . $invoice->getUuid());
        $values = $crawler->filter('form[name="payment"]')->form()->getPhpValues();
        $values['payment']['payment_method'] = (string) $cash->getId();
        $values['payment']['amount'] = '1200.00';
        unset($values['payment']['capture_online']);

        $this->browser->followRedirects();
        $this->browser->request(Request::METHOD_POST, '/payments/create/' . $invoice->getUuid(), $values);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', '€200.00 was paid on top of the invoice total. Please contact the sender of the invoice about it.');
        self::assertSelectorTextNotContains('body', 'Client credit is in');
    }

    /**
     * @return iterable<string, array{string, int, PaymentStatus}>
     */
    public static function cancelledInvoiceProvider(): iterable
    {
        yield 'same currency' => ['USD', 125000, PaymentStatus::Credit];
        yield 'another currency' => ['EUR', 100000, PaymentStatus::Captured];
    }

    #[DataProvider('cancelledInvoiceProvider')]
    public function testCancellingCreditsPaymentsOnlyInTheCreditsCurrency(string $currency, int $credit, PaymentStatus $status): void
    {
        $invoice = $this->createInvoice($currency);
        $payment = new Payment();
        $payment->setStatus(PaymentStatus::Captured);
        $payment->setTotalAmount(25000);
        $payment->setCurrencyCode($currency);
        $payment->setClient($this->client($invoice));

        $invoice->addPayment($payment);
        $this->entityManager()->persist($payment);
        $this->entityManager()->flush();

        new InvoiceCancelListener(self::getContainer()->get('doctrine'))->onInvoiceCancelled(new InvoiceEvent($invoice));

        $invoice = $this->reload($invoice);
        $payment = $invoice->getPayments()->first();
        self::assertInstanceOf(Payment::class, $payment);
        self::assertSame($status, $payment->getStatus());
        self::assertTrue(BigInteger::of($credit)->isEqualTo($this->client($invoice)->getCredit()->getValue()));
    }

    /**
     * A pending invoice, of 1000.00 by default, for a client that now uses USD and has 1000.00 of credit.
     */
    private function createInvoice(string $currency, int $price = 100000, Discount $discount = new Discount()): Invoice
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'USD']);
        $contact = ContactFactory::createOne(['client' => $client, 'company' => $this->company]);
        $client->getCredit()->setValue(100000);

        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => InvoiceStatus::Pending,
            'currencyCode' => $currency,
            'paidDate' => null,
            'discount' => $discount,
            'users' => [$contact],
            'lines' => [new Line()->setDescription('Consulting')->setPrice($price)->setQty(1)->updateTotal()],
        ]);
        $this->entityManager()->flush();

        return $invoice;
    }

    private function reload(Invoice $invoice): Invoice
    {
        $this->entityManager()->clear();
        $reloaded = $this->entityManager()->find(Invoice::class, $invoice->getId());
        self::assertInstanceOf(Invoice::class, $reloaded);

        return $reloaded;
    }

    private function client(Invoice $invoice): Client
    {
        $client = $invoice->getClient();
        self::assertInstanceOf(Client::class, $client);

        return $client;
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
