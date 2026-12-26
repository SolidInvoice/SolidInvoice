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

use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version30200_25;
use Psr\Log\NullLogger;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\PaymentBundle\Entity\PaymentMethod;
use SolidInvoice\PaymentBundle\Repository\PaymentMethodRepository;
use SolidInvoice\PaymentBundle\Test\Factory\PaymentMethodFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use function array_map;

final class InternalOfflinePaymentMethodsMigrationTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testClientsAreNoLongerOfferedOfflineMethods(): void
    {
        foreach (['legacy_cash' => 'offline', 'online' => 'stripe_checkout'] as $gateway => $factory) {
            PaymentMethodFactory::createOne([
                'company' => $this->company,
                'name' => $gateway,
                'gatewayName' => $gateway,
                'factoryName' => $factory,
                'internal' => false,
                'enabled' => true,
            ]);
        }

        self::assertSame(['legacy_cash', 'online'], $this->methodsOfferedToClients());

        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $migration = new Version30200_25($connection, new NullLogger());
        $migration->up(new Schema());

        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }

        self::assertSame(['online'], $this->methodsOfferedToClients());
    }

    /**
     * @return list<string|null>
     */
    private function methodsOfferedToClients(): array
    {
        return array_map(
            static fn (PaymentMethod $method): ?string => $method->getGatewayName(),
            self::getContainer()->get(PaymentMethodRepository::class)->getAvailablePaymentMethods(false),
        );
    }
}
