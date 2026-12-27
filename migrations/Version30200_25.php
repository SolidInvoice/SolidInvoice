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
use Doctrine\Migrations\AbstractMigration;
use SolidInvoice\CoreBundle\Doctrine\Type\BigIntegerType;
use SolidInvoice\InvoiceBundle\Entity\Invoice;

final class Version30200_25 extends AbstractMigration
{
    private const string COLUMN = 'credited_overpayment';

    public function getDescription(): string
    {
        return 'Add the credited_overpayment column to invoices';
    }

    public function isTransactional(): bool
    {
        // MySQL and MariaDB commit implicitly on DDL. AbstractMySQLPlatform, because
        // MariaDBPlatform is a sibling of MySQLPlatform rather than a subclass.
        return ! $this->platform instanceof AbstractMySQLPlatform && ! $this->platform instanceof OraclePlatform;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable(Invoice::TABLE_NAME);

        if (! $table->hasColumn(self::COLUMN)) {
            $table->addColumn(self::COLUMN, BigIntegerType::NAME, ['notnull' => false]);
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable(Invoice::TABLE_NAME);

        if ($table->hasColumn(self::COLUMN)) {
            $table->dropColumn(self::COLUMN);
        }
    }
}
