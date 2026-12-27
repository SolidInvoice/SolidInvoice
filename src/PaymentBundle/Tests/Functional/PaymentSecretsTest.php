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

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Payum\Core\Storage\StorageInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\CoreBundle\Test\LiveComponentTest;
use SolidInvoice\PaymentBundle\Entity\PaymentMethod;
use SolidInvoice\PaymentBundle\Twig\Components\PaymentSettings;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * Gateway credentials are encrypted in the database and never printed back into the settings page.
 */
#[CoversClass(PaymentSettings::class)]
#[CoversClass(PaymentMethod::class)]
#[Group('functional')]
final class PaymentSecretsTest extends LiveComponentTest
{
    private const string SECRET = 'do-not-print-me';

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function gateways(): iterable
    {
        yield 'Stripe Checkout' => ['stripe_checkout', ['publishable_key' => 'visible', 'secret_key' => self::SECRET]];
        yield 'Stripe.js' => ['stripe_js', ['publishable_key' => 'visible', 'secret_key' => self::SECRET]];
        yield 'PayPal Express' => ['paypal_express_checkout', ['username' => 'visible', 'password' => self::SECRET, 'signature' => self::SECRET]];
        yield 'PayPal Pro' => ['paypal_pro_checkout', ['username' => 'visible', 'password' => self::SECRET, 'partner' => 'p', 'vendor' => 'v']];
        yield 'Klarna Checkout' => ['klarna_checkout', ['merchant_id' => 'visible', 'secret' => self::SECRET]];
        yield 'Klarna Invoice' => ['klarna_invoice', ['eid' => 'visible', 'secret' => self::SECRET]];
        yield 'Payex' => ['payex', ['account_number' => 'visible', 'encryption_key' => self::SECRET]];
        yield 'Authorize.Net' => ['authorize_net_aim', ['login_id' => 'visible', 'transaction_key' => self::SECRET]];
        yield 'Be2bill Direct' => ['be2bill_direct', ['identifier' => 'visible', 'password' => self::SECRET]];
        yield 'Be2bill Offsite' => ['be2bill_offsite', ['identifier' => 'visible', 'password' => self::SECRET]];
    }

    /**
     * @param array<string, string> $config
     */
    #[DataProvider('gateways')]
    public function testSavedCredentialsAreEncryptedAndNotPrintedBack(string $gateway, array $config): void
    {
        $this->save($gateway, ['name' => 'Test Gateway', 'config' => $config, 'enabled' => true]);

        $stored = $this->storedConfig();
        self::assertStringNotContainsString(self::SECRET, $stored);
        self::assertStringNotContainsString('visible', $stored);
        self::assertEquals($config, array_intersect_key($this->gatewayConfig(), $config));

        $page = $this->component('test-gateway')->render()->toString();
        self::assertStringContainsString('visible', $page);
        self::assertStringNotContainsString(self::SECRET, $page);
    }

    public function testCredentialsSavedBeforeEncryptionAreEncryptedOnTheNextSave(): void
    {
        $config = ['publishable_key' => 'visible', 'secret_key' => self::SECRET];
        $values = ['name' => 'Test Gateway', 'config' => $config, 'enabled' => true];

        $this->save('stripe_checkout', $values);
        self::getContainer()->get(Connection::class)->executeStatement(
            "UPDATE payment_methods SET config = ? WHERE gateway_name = 'test-gateway'",
            [json_encode($config, JSON_THROW_ON_ERROR)],
        );
        self::assertStringContainsString(self::SECRET, $this->storedConfig());

        $this->save('test-gateway', $values);

        self::assertStringNotContainsString(self::SECRET, $this->storedConfig());
        self::assertSame($config, $this->gatewayConfig());
    }

    /**
     * @param array<string, mixed> $values
     */
    private function save(string $method, array $values): void
    {
        $this->component($method)->set('payment_methods', $values)->call('save');
    }

    private function component(string $method): TestLiveComponent
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return $this->createLiveComponent(name: PaymentSettings::class, data: ['method' => $method], client: $this->client)->actingAs($this->getUser());
    }

    private function storedConfig(): string
    {
        $config = self::getContainer()->get(Connection::class)->fetchOne("SELECT config FROM payment_methods WHERE gateway_name = 'test-gateway'");
        self::assertIsString($config);

        return $config;
    }

    /**
     * What Payum gets when it takes a payment.
     *
     * @return array<string, mixed>
     */
    private function gatewayConfig(): array
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $storage = self::getContainer()->get('payum.dynamic_gateways.encrypted_config_storage');
        self::assertInstanceOf(StorageInterface::class, $storage);

        $method = $storage->findBy(['gatewayName' => 'test-gateway'])[0] ?? null;
        self::assertInstanceOf(PaymentMethod::class, $method);

        return $method->getConfig() ?? [];
    }
}
