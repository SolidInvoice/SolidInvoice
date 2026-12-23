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
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\UserBundle\Entity\User;

final class Version30200_22 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the timezone, locale and preferences columns to users, and the timezone column to companies';
    }

    public function isTransactional(): bool
    {
        // MySQL and MariaDB commit implicitly on DDL. AbstractMySQLPlatform, because
        // MariaDBPlatform is a sibling of MySQLPlatform rather than a subclass.
        return ! $this->platform instanceof AbstractMySQLPlatform && ! $this->platform instanceof OraclePlatform;
    }

    public function up(Schema $schema): void
    {
        $users = $schema->getTable(User::TABLE_NAME);

        if (! $users->hasColumn('timezone')) {
            $users->addColumn('timezone', Types::STRING, ['length' => 64, 'notnull' => false]);
        }

        if (! $users->hasColumn('locale')) {
            $users->addColumn('locale', Types::STRING, ['length' => 16, 'notnull' => false]);
        }

        if (! $users->hasColumn('preferences')) {
            $users->addColumn('preferences', Types::JSON, ['notnull' => false]);
        }

        $companies = $schema->getTable(Company::TABLE_NAME);

        if (! $companies->hasColumn('timezone')) {
            $companies->addColumn('timezone', Types::STRING, ['length' => 64, 'notnull' => false]);
        }
    }

    public function down(Schema $schema): void
    {
        $users = $schema->getTable(User::TABLE_NAME);

        foreach (['timezone', 'locale', 'preferences'] as $column) {
            if ($users->hasColumn($column)) {
                $users->dropColumn($column);
            }
        }

        $companies = $schema->getTable(Company::TABLE_NAME);

        if ($companies->hasColumn('timezone')) {
            $companies->dropColumn('timezone');
        }
    }
}
