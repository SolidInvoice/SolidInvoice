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

/**
 * 30200_18 gives idx_cfv_field a leading company_id, and the field_id foreign key then needs an
 * index of its own: the one idx_cfv_field is now. It is renamed in a migration of its own because
 * in one schema diff, MySQL gets the new idx_cfv_field created before the old one is renamed.
 */
final class Version30200_17 extends AbstractMigration
{
    private const string TABLE = 'custom_field_value';

    private const string OLD_NAME = 'idx_cfv_field';

    private const string NEW_NAME = 'IDX_EC7B05443707B0';

    public function getDescription(): string
    {
        return 'Rename the index on custom_field_value.field_id, freeing idx_cfv_field for 30200_18';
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

        if ($table->hasIndex(self::OLD_NAME) && $table->getIndex(self::OLD_NAME)->getColumns() === ['field_id'] && ! $table->hasIndex(self::NEW_NAME)) {
            $table->renameIndex(self::OLD_NAME, self::NEW_NAME);
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable(self::TABLE);

        if ($table->hasIndex(self::NEW_NAME) && ! $table->hasIndex(self::OLD_NAME)) {
            $table->renameIndex(self::NEW_NAME, self::OLD_NAME);
        }
    }
}
