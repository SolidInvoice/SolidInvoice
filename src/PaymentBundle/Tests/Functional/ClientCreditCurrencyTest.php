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
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use SolidInvoice\ClientBundle\Entity\Client;
use SolidInvoice\ClientBundle\Entity\Credit;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\ClientBundle\Test\Factory\ContactFactory;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\CoreBundle\Entity\Discount;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\InvoiceBundle\Entity\Line;
use SolidInvoice\InvoiceBundle\Enum\InvoiceStatus;
use SolidInvoice\InvoiceBundle\Exception\InvalidTransitionException;
use SolidInvoice\InvoiceBundle\Model\Graph;
use SolidInvoice\InvoiceBundle\Test\Factory\InvoiceFactory;
use SolidInvoice\PaymentBundle\Entity\Payment;
use SolidInvoice\PaymentBundle\Entity\PaymentMethod;
use SolidInvoice\PaymentBundle\Enum\PaymentStatus;
use SolidInvoice\PaymentBundle\Event\PaymentCompleteEvent;
use SolidInvoice\PaymentBundle\Event\PaymentEvents;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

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

    public function testAnOverpaymentInTheCreditsCurrencyIsCredited(): void
    {
        $invoice = $this->createInvoice('USD');

        $this->payCash($invoice, '1200.00');

        self::assertSelectorTextContains('body', 'Payment has been completed');
        $this->assertInvoice($invoice, InvoiceStatus::Paid, 1, 120000);
    }

    public function testAnOverpaymentInAnotherCurrencyIsRejected(): void
    {
        $invoice = $this->createInvoice('EUR');

        $this->payCash($invoice, '1000.01');

        self::assertSelectorTextContains('body', 'Amount captured exceeds outstanding balance');
        $this->assertInvoice($invoice, InvoiceStatus::Pending, 0, 100000);
    }

    #[TestWith(['400.00', InvoiceStatus::Pending])]
    #[TestWith(['1000.00', InvoiceStatus::Paid])]
    public function testAnInvoiceInAnotherCurrencyCanBePaidUpToItsBalance(string $amount, InvoiceStatus $status): void
    {
        $invoice = $this->createInvoice('EUR');

        $this->payCash($invoice, $amount);

        self::assertSelectorTextContains('body', 'Payment has been completed');
        $this->assertInvoice($invoice, $status, 1, 100000);
    }

    /**
     * The client's currency changed while the client was paying at the gateway.
     */
    public function testAnOverpaymentThatWasAlreadyTakenIsKeptButNotCredited(): void
    {
        $invoice = $this->createInvoice('EUR');
        $payment = new Payment();
        $payment->setStatus(PaymentStatus::Captured);
        $payment->setTotalAmount(120000);
        $payment->setCurrencyCode('EUR');
        $payment->setClient($this->client($invoice));

        $invoice->addPayment($payment);
        $this->entityManager()->persist($payment);
        $this->entityManager()->flush();

        self::getContainer()->get(EventDispatcherInterface::class)->dispatch(new PaymentCompleteEvent($payment), PaymentEvents::PAYMENT_COMPLETE);

        $this->assertInvoice($invoice, InvoiceStatus::Paid, 1, 100000);
    }

    /**
     * 10% off 10.05 is 9.045, which is stored as 9.04.
     */
    #[TestWith(['USD', '9.04', 100000])]
    #[TestWith(['EUR', '9.04', 100000])]
    #[TestWith(['USD', '10.04', 100100])]
    public function testAnInvoiceWhoseDiscountLeavesAFractionOfACentCanBePaid(string $currency, string $amount, int $credit): void
    {
        $invoice = $this->createInvoice($currency, 1005, new Discount()->setType(Discount::TYPE_PERCENTAGE)->setValue(10));

        $this->payCash($invoice, $amount);

        self::assertSelectorTextContains('body', 'Payment has been completed');
        $this->assertInvoice($invoice, InvoiceStatus::Paid, 1, $credit);
    }

    /**
     * @return iterable<string, array{string, int, int, PaymentStatus}>
     */
    public static function cancelledInvoiceProvider(): iterable
    {
        yield 'same currency' => ['USD', 125000, 100000, PaymentStatus::Credit];
        yield 'another currency' => ['EUR', 100000, 75000, PaymentStatus::Captured];
    }

    #[DataProvider('cancelledInvoiceProvider')]
    public function testCancellingCreditsPaymentsOnlyInTheCreditsCurrency(string $currency, int $credit, int $balance, PaymentStatus $status): void
    {
        $invoice = $this->createInvoice($currency);
        $this->addPayment($invoice, 25000);
        $this->addPayment($invoice, 25000, PaymentStatus::Failed);

        $this->cancel($invoice);

        $invoice = $this->reload($invoice);
        self::assertSame(InvoiceStatus::Cancelled, $invoice->getStatus());
        self::assertEqualsCanonicalizing(
            [$status->value, PaymentStatus::Failed->value],
            $invoice->getPayments()->map(static fn (Payment $payment): ?string => $payment->getStatus()?->value)->toArray(),
        );
        self::assertTrue(BigInteger::of($balance)->isEqualTo($invoice->getBalance()), (string) $invoice->getBalance());
        self::assertTrue(BigInteger::of($credit)->isEqualTo($this->client($invoice)->getCredit()->getValue()));
    }

    public function testCancellingCreditsTheClientThatPaid(): void
    {
        $invoice = $this->createInvoice('USD');
        $this->addPayment($invoice, 25000);
        $firstClient = $this->client($invoice);

        $invoice->setClient($this->client($this->createInvoice('USD')));
        $this->addPayment($invoice, 10000);

        $this->cancel($invoice);

        $invoice = $this->reload($invoice);
        self::assertSame('110000', (string) $this->client($invoice)->getCredit()->getValue());

        $firstClient = $this->entityManager()->find(Client::class, $firstClient->getId());
        self::assertInstanceOf(Client::class, $firstClient);
        self::assertSame('125000', (string) $firstClient->getCredit()->getValue());
    }

    public function testCancellingKeepsThePaymentWhenTheCreditCannotBeSaved(): void
    {
        $invoice = $this->createInvoice('USD');
        $this->addPayment($invoice, 25000);

        $em = $this->entityManager();
        $em->getEventManager()->addEventListener(Events::preUpdate, new class() {
            public function preUpdate(PreUpdateEventArgs $event): void
            {
                if ($event->getObject() instanceof Credit) {
                    throw new RuntimeException('The credit cannot be saved');
                }
            }
        });

        try {
            $this->cancel($invoice);
            self::fail('Cancelling should fail');
        } catch (RuntimeException $exception) {
            self::assertSame('The credit cannot be saved', $exception->getMessage());
        }

        // The invoice too, so it can be cancelled again.
        self::assertSame(['captured'], $this->stored(Payment::class, 'status'));
        self::assertSame(['pending'], $this->stored(Invoice::class, 'status'));
        self::assertEquals([100000], $this->stored(Credit::class, 'value_amount'));
    }

    public function testCancellingCreditsAnArchivedClient(): void
    {
        $invoice = $this->createInvoice('USD');
        $this->addPayment($invoice, 25000);
        $this->client($invoice)->archive();

        $em = $this->entityManager();
        $em->flush();
        $em->clear();

        $invoice = $em->getRepository(Invoice::class)->findOneBy([]);
        self::assertInstanceOf(Invoice::class, $invoice);
        $this->cancel($invoice);

        self::assertSame(['credit'], $this->stored(Payment::class, 'status'));
        self::assertSame(['cancelled'], $this->stored(Invoice::class, 'status'));
        self::assertEquals([125000], $this->stored(Credit::class, 'value_amount'));
        self::assertTrue($em->getFilters()->isEnabled('archivable'));
    }

    public function testCancellingIsRefusedWhenTheInvoiceWasPaidMeanwhile(): void
    {
        $invoice = $this->createInvoice('USD');
        $this->addPayment($invoice, 120000);

        // As another request does, after this one has loaded the invoice as pending.
        $em = $this->entityManager();
        $em->getConnection()->executeStatement('UPDATE ' . $em->getClassMetadata(Invoice::class)->getTableName() . " SET status = 'paid'");

        try {
            $this->cancel($invoice);
            self::fail('Cancelling should fail');
        } catch (InvalidTransitionException) {
        }

        // A later save in the same request must not cancel it either.
        $em->flush();

        self::assertSame(['captured'], $this->stored(Payment::class, 'status'));
        self::assertSame(['paid'], $this->stored(Invoice::class, 'status'));
        self::assertEquals([100000], $this->stored(Credit::class, 'value_amount'));
    }

    #[TestWith(['deductCredit', 100000])]
    #[TestWith(['addCredit', 150000])]
    public function testChangingCreditKeepsWhatWasAddedMeanwhile(string $method, int $credit): void
    {
        $client = $this->client($this->createInvoice('USD'));

        // As a cancellation in another request does, after this one has loaded the credit as 1000.00.
        $em = $this->entityManager();
        $em->getConnection()->executeStatement('UPDATE ' . $em->getClassMetadata(Credit::class)->getTableName() . ' SET value_amount = 125000');

        $em->getRepository(Credit::class)->{$method}($client, 25000);

        self::assertEquals([$credit], $this->stored(Credit::class, 'value_amount'));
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
            'tax' => BigInteger::zero(),
            'users' => [$contact],
            'lines' => [new Line()->setDescription('Consulting')->setPrice($price)->setQty(1)->updateTotal()],
        ]);
        $this->entityManager()->flush();

        return $invoice;
    }

    private function addPayment(Invoice $invoice, int $amount, PaymentStatus $status = PaymentStatus::Captured): void
    {
        $payment = new Payment();
        $payment->setStatus($status);
        $payment->setTotalAmount($amount);
        $payment->setCurrencyCode($invoice->getCurrency()->getCode());
        $payment->setClient($this->client($invoice));

        $invoice->addPayment($payment);
        $this->entityManager()->persist($payment);
        $this->entityManager()->flush();
    }

    /**
     * @param class-string $entity
     *
     * @return list<mixed>
     */
    private function stored(string $entity, string $column): array
    {
        $em = $this->entityManager();

        return $em->getConnection()->fetchFirstColumn('SELECT ' . $column . ' FROM ' . $em->getClassMetadata($entity)->getTableName());
    }

    private function cancel(Invoice $invoice): void
    {
        $stateMachine = self::getContainer()->get('state_machine.invoice');
        self::assertInstanceOf(WorkflowInterface::class, $stateMachine);
        $stateMachine->apply($invoice, Graph::TRANSITION_CANCEL);
    }

    private function payCash(Invoice $invoice, string $amount): void
    {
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
    }

    private function assertInvoice(Invoice $invoice, InvoiceStatus $status, int $payments, int $credit): void
    {
        $invoice = $this->reload($invoice);
        self::assertSame($status, $invoice->getStatus());
        self::assertCount($payments, $invoice->getPayments());
        self::assertTrue(BigInteger::of($credit)->isEqualTo($this->client($invoice)->getCredit()->getValue()));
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
