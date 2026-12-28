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
use Payum\Core\GatewayInterface;
use Payum\Core\Payum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\ClientBundle\Test\Factory\ContactFactory;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Test\Factory\CompanyFactory;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\InvoiceBundle\Enum\InvoiceStatus;
use SolidInvoice\InvoiceBundle\Test\Factory\InvoiceFactory;
use SolidInvoice\PaymentBundle\Entity\PaymentMethod;
use SolidInvoice\PaymentBundle\Test\Factory\PaymentMethodFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Two companies can give their gateway the same name, and a payment link only stores that name.
 */
#[Group('functional')]
final class PaymentGatewayCompanyTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    /**
     * @return iterable<string, array{bool, bool}>
     */
    public static function selectedCompanies(): iterable
    {
        yield 'no company selected' => [false, false];
        yield 'the other company selected' => [true, false];
        yield 'the other gateway used earlier by the same process' => [false, true];
    }

    #[DataProvider('selectedCompanies')]
    public function testAPaymentUsesTheGatewayOfTheCompanyThatSentTheInvoice(bool $selectOther, bool $useOtherFirst): void
    {
        self::ensureKernelShutdown();
        $browser = self::createClient();
        $browser->disableReboot();

        // Created first, so it is the one a lookup by name alone finds.
        $other = CompanyFactory::createOne();
        $this->inCompany($other, fn (): PaymentMethod => $this->createStripe($other, 'pk_test_other'));

        $selector = self::getContainer()->get(CompanySelector::class);
        $selector->switchCompany($this->company->getId());

        $company = self::getContainer()->get(EntityManagerInterface::class)->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);
        $method = $this->createStripe($company, 'pk_test_own');
        $client = ClientFactory::createOne(['company' => $company, 'currencyCode' => 'USD']);
        $invoice = InvoiceFactory::createOne([
            'company' => $company,
            'client' => $client,
            'status' => InvoiceStatus::Pending,
            'total' => 10000,
            'balance' => 10000,
            'baseTotal' => 10000,
            'tax' => 0,
            'users' => [ContactFactory::createOne(['client' => $client, 'company' => $company, 'email' => 'payer@acmeplumbing.co.za'])],
        ]);

        $selector->reset();

        $path = '/payments/create/' . $invoice->getUuid();
        $crawler = $browser->request(Request::METHOD_GET, $path);
        $browser->request(Request::METHOD_POST, $path, ['payment' => [
            'payment_method' => (string) $method->getId(),
            'amount' => '100.00',
            '_token' => $crawler->filter('[name="payment[_token]"]')->attr('value'),
        ]]);
        self::assertResponseRedirects();
        $captureUrl = (string) $browser->getResponse()->headers->get('Location');
        self::assertStringContainsString('/payment/capture/', $captureUrl);

        // The next page is a new request, which starts without what the last one selected.
        $selector->reset();
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        if ($useOtherFirst) {
            $this->inCompany($other, static fn (): GatewayInterface => self::getContainer()->get(Payum::class)->getGateway('stripe'));
            $selector->reset();
        }

        if ($selectOther) {
            $selector->switchCompany($other->getId());
        }

        $browser->request(Request::METHOD_GET, $captureUrl);

        $page = (string) $browser->getResponse()->getContent();
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('pk_test_own', $page);
        self::assertStringNotContainsString('pk_test_other', $page);
    }

    private function createStripe(Company $company, string $publishableKey): PaymentMethod
    {
        return PaymentMethodFactory::createOne([
            'company' => $company,
            'name' => 'Stripe',
            'gatewayName' => 'stripe',
            'factoryName' => 'stripe_js',
            'config' => ['publishable_key' => $publishableKey, 'secret_key' => 'sk_test'],
            'internal' => false,
            'enabled' => true,
        ]);
    }
}
