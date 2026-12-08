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
use Symfony\Bridge\Doctrine\Types\UlidType;

final class Version30200_15 extends AbstractMigration
{
    private const string TABLE = 'user_company';

    public function getDescription(): string
    {
        return 'Add an id and a creation time to user_company, the platform\'s tenant membership (filled in by 30200_16)';
    }

    public function isTransactional(): bool
    {
        // MySQL and MariaDB commit implicitly on DDL. AbstractMySQLPlatform, because
        // MariaDBPlatform is a sibling of MySQLPlatform rather than a subclass.
        return ! $this->platform instanceof AbstractMySQLPlatform && ! $this->platform instanceof OraclePlatform;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable(self::TABLE);

        // Nullable until 30200_16 has given every existing row a value.
        if (! $table->hasColumn('id')) {
            $table->addColumn('id', UlidType::NAME, ['notnull' => false]);
        }

        if (! $table->hasColumn('created_at')) {
            $table->addColumn('created_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable(self::TABLE);

        if ($table->hasColumn('created_at')) {
            $table->dropColumn('created_at');
        }

        if ($table->hasColumn('id')) {
            $table->dropColumn('id');
        }
    }
}
