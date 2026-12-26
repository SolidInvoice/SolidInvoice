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

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * @see \SolidInvoice\CoreBundle\Tests\Migration\InternalOfflinePaymentMethodsMigrationTest
 */
final class Version30200_25 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Mark every offline payment method as internal, which 2.2.0 and 2.2.1 did not do when one was set up';
    }

    public function isTransactional(): bool
    {
        return ! $this->platform instanceof AbstractMySQLPlatform && ! $this->platform instanceof OraclePlatform;
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'UPDATE payment_methods SET internal = ? WHERE factory = ? AND (internal = ? OR internal IS NULL)',
            [true, 'offline', false],
            [Types::BOOLEAN, Types::STRING, Types::BOOLEAN],
        );
    }

    public function down(Schema $schema): void
    {
        // Nothing to undo: an offline method is always internal, and which rows were not is not recorded.
    }
}
