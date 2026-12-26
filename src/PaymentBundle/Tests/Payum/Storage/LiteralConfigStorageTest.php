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

namespace SolidInvoice\PaymentBundle\Tests\Payum\Storage;

use Carbon\Carbon;
use Defuse\Crypto\Key;
use Payum\Core\Bridge\Defuse\Security\DefuseCypher;
use Payum\Core\Reply\HttpResponse;
use Payum\Stripe\Request\Api\ObtainToken;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\PaymentBundle\Test\Factory\PaymentMethodFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Gateway settings are typed by users, so they reach the gateway exactly as they were typed.
 */
final class LiteralConfigStorageTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    /**
     * @return iterable<string, array{string}>
     */
    public static function settings(): iterable
    {
        yield 'ordinary key' => ['pk_test_abc'];
        yield 'container parameter' => ['%kernel.environment%'];
        yield 'unknown parameter' => ['%not.a.parameter%'];
        yield 'service' => ['@event_dispatcher'];
        yield 'static method' => [Carbon::class . '::getLocale'];
    }

    #[DataProvider('settings')]
    public function testASettingReachesTheGatewayAsTyped(string $setting): void
    {
        // The secret in the test environment is not an encryption key.
        self::getContainer()->set('payum.dynamic_gateways.cypher', new DefuseCypher(Key::createNewRandomKey()->saveToAsciiSafeString()));

        PaymentMethodFactory::createOne([
            'company' => $this->company,
            'gatewayName' => 'stripe',
            'factoryName' => 'stripe_checkout',
            'config' => ['publishable_key' => $setting, 'secret_key' => 'sk_test'],
        ]);

        try {
            self::getContainer()->get('payum')->getGateway('stripe')->execute(new ObtainToken(['amount' => 100, 'currency' => 'USD']));
            self::fail('The gateway should ask for a card');
        } catch (HttpResponse $reply) {
            self::assertSame($setting, new Crawler($reply->getContent())->filter('[data-key]')->attr('data-key'));
        }
    }
}
