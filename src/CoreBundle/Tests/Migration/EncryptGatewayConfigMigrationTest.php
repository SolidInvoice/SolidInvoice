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

namespace SolidInvoice\CoreBundle\Tests\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version30200_26;
use Payum\Core\Security\CypherInterface;
use Payum\Core\Storage\StorageInterface;
use PHPUnit\Framework\Assert;
use Psr\Log\NullLogger;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\PaymentBundle\Entity\PaymentMethod;
use SolidInvoice\PaymentBundle\Test\Factory\PaymentMethodFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class EncryptGatewayConfigMigrationTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    private const array CONFIG = ['publishable_key' => 'pk', 'secret_key' => 'plain-text-secret', 'sandbox' => true];

    public function testEncryptsPlainTextSettingsOnce(): void
    {
        foreach (['stripe' => self::CONFIG, 'offline' => []] as $gateway => $config) {
            PaymentMethodFactory::createOne(['company' => $this->company, 'gatewayName' => $gateway, 'config' => $config]);
        }

        self::assertStringContainsString('plain-text-secret', $this->stored('stripe'));
        $offline = $this->stored('offline');

        self::assertSame(1, $this->migrate());

        self::assertStringNotContainsString('plain-text-secret', $this->stored('stripe'));
        self::assertSame($offline, $this->stored('offline'));

        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $storage = self::getContainer()->get('payum.dynamic_gateways.encrypted_config_storage');
        self::assertInstanceOf(StorageInterface::class, $storage);
        $method = $storage->findBy(['gatewayName' => 'stripe'])[0] ?? null;
        self::assertInstanceOf(PaymentMethod::class, $method);
        self::assertEquals(self::CONFIG, $method->getConfig());

        self::assertSame(0, $this->migrate());
    }

    /**
     * @return int how many rows it changed
     */
    private function migrate(): int
    {
        $connection = $this->connection();
        $migration = new Version30200_26($connection, new NullLogger(), static function (): CypherInterface {
            $cypher = self::getContainer()->get('payum.dynamic_gateways.cypher');
            Assert::assertInstanceOf(CypherInterface::class, $cypher);

            return $cypher;
        });
        $migration->up(new Schema());

        $changed = 0;

        foreach ($migration->getSql() as $query) {
            $changed += (int) $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }

        return $changed;
    }

    private function stored(string $gateway): string
    {
        $config = $this->connection()->fetchOne('SELECT config FROM payment_methods WHERE gateway_name = ?', [$gateway]);
        self::assertIsString($config);

        return $config;
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}
