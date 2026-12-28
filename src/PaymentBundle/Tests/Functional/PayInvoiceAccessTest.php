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

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\ClientBundle\Test\Factory\ContactFactory;
use SolidInvoice\CoreBundle\Test\Factory\CompanyFactory;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\InvoiceBundle\Enum\InvoiceStatus;
use SolidInvoice\InvoiceBundle\Test\Factory\InvoiceFactory;
use SolidInvoice\PaymentBundle\Entity\Payment;
use SolidInvoice\PaymentBundle\Entity\PaymentMethod;
use SolidInvoice\PaymentBundle\Test\Factory\PaymentMethodFactory;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Who may record a payment by hand on the public payment page.
 */
#[Group('functional')]
final class PayInvoiceAccessTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private Invoice $invoice;

    private PaymentMethod $cash;

    private PaymentMethod $online;

    protected function setUp(): void
    {
        parent::setUp();

        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'USD']);
        $contact = ContactFactory::createOne(['client' => $client, 'company' => $this->company, 'email' => 'payer@example.com']);

        $this->invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => InvoiceStatus::Pending,
            'total' => 10000,
            'balance' => 10000,
            'baseTotal' => 10000,
            'tax' => 0,
            'users' => [$contact],
        ]);

        $this->cash = $this->createMethod('Petty Cash', 'petty_cash', 'offline', true);
        $this->online = $this->createMethod('Stripe', 'stripe', 'stripe_checkout', false);
    }

    public function testAMemberRecordsACashPayment(): void
    {
        $browser = $this->browserFor($this->createUser([$this->company]));

        $this->pay($browser, $this->cash);

        self::assertSame(1, $this->capturedCount());
    }

    public function testAnAnonymousPayerCannotUseAnInternalMethod(): void
    {
        $this->pay($this->browserFor(null), $this->cash);

        self::assertSame(0, $this->paymentCount());
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function nonMembers(): iterable
    {
        yield 'without any company' => [false];
        yield 'with a company of their own' => [true];
    }

    #[DataProvider('nonMembers')]
    public function testASignedInNonMemberCannotRecordAPayment(bool $ownCompany): void
    {
        $browser = $this->browserFor($this->createUser($ownCompany ? [CompanyFactory::createOne()] : []));

        $this->pay($browser, $this->cash);
        $this->pay($browser, $this->online);

        self::assertSame(0, $this->paymentCount());
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function halfSignedInUsers(): iterable
    {
        yield 'member of the company' => [true];
        yield 'member of another company' => [false];
    }

    /**
     * A login waiting for its second factor carries a user, but is not signed in.
     */
    #[DataProvider('halfSignedInUsers')]
    public function testALoginAwaitingItsSecondFactorCannotSkipTheGateway(bool $member): void
    {
        $user = $this->createUser([$member ? $this->company : CompanyFactory::createOne()], 'JBSWY3DPEHPK3PXP');
        $browser = $this->browserFor(null);
        $browser->request(Request::METHOD_GET, '/login');
        $browser->submit($browser->getCrawler()->filter('form')->form([
            '_username' => $user->getEmail(),
            '_password' => 'password',
        ]));
        $browser->request(Request::METHOD_GET, '/dashboard');
        self::assertResponseRedirects();
        self::assertStringEndsWith('/2fa', (string) $browser->getResponse()->headers->get('Location'));

        $this->pay($browser, $this->online);

        self::assertSame(0, $this->capturedCount());

        $crawler = $browser->request(Request::METHOD_GET, '/payments/create/' . $this->invoice->getUuid());

        if (! $member) {
            self::assertResponseRedirects();

            return;
        }

        // The page is the one a client sees, without the links and client details for members.
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('span.client-name'));
        self::assertCount(0, $crawler->filter('.client-name-link, .client-credit-badge, .invoice-id-link'));
    }

    /**
     * Submits every field a member could, with "capture online" left unticked.
     */
    private function pay(KernelBrowser $browser, PaymentMethod $method): void
    {
        $path = '/payments/create/' . $this->invoice->getUuid();
        $crawler = $browser->request(Request::METHOD_GET, $path);
        $token = $crawler->filter('[name="payment[_token]"]');

        $browser->request(Request::METHOD_POST, $path, [
            'payment' => [
                'payment_method' => (string) $method->getId(),
                'amount' => '100.00',
                '_token' => $token->count() > 0 ? $token->attr('value') : '',
            ],
        ]);
    }

    private function browserFor(?User $user): KernelBrowser
    {
        self::ensureKernelShutdown();
        $browser = self::createClient();

        if ($user instanceof User) {
            $browser->loginUser($user);
        }

        return $browser;
    }

    /**
     * @param list<object> $companies
     */
    private function createUser(array $companies, ?string $totpSecret = null): User
    {
        $user = UserFactory::createOne([
            'companies' => $companies,
            'password' => self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword(new User(), 'password'),
        ]);

        if ($totpSecret !== null) {
            $user->setTotpSecret($totpSecret);
            self::getContainer()->get(EntityManagerInterface::class)->flush();
        }

        return $user;
    }

    private function createMethod(string $name, string $gateway, string $factory, bool $internal): PaymentMethod
    {
        return PaymentMethodFactory::createOne([
            'company' => $this->company,
            'name' => $name,
            'gatewayName' => $gateway,
            'factoryName' => $factory,
            'internal' => $internal,
            'enabled' => true,
        ]);
    }

    private function paymentCount(): int
    {
        return $this->fetchCount('SELECT COUNT(*) FROM ' . $this->paymentTable());
    }

    private function capturedCount(): int
    {
        return $this->fetchCount('SELECT COUNT(*) FROM ' . $this->paymentTable() . " WHERE status = 'captured'");
    }

    private function paymentTable(): string
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getClassMetadata(Payment::class)->getTableName();
    }

    private function fetchCount(string $sql): int
    {
        return (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne($sql);
    }
}
