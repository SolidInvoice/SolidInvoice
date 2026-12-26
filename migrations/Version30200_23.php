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

final class Version30200_23 extends AbstractMigration
{
    private const string INVITATION = 'platform_tenant_invitation';

    private const string REMINDER = 'invitation_reminders';

    public function getDescription(): string
    {
        return "Add the platform's invitations, member roles and company week start (filled in by 30200_24)";
    }

    public function isTransactional(): bool
    {
        // MySQL and MariaDB commit implicitly on DDL. AbstractMySQLPlatform, because
        // MariaDBPlatform is a sibling of MySQLPlatform rather than a subclass.
        return ! $this->platform instanceof AbstractMySQLPlatform && ! $this->platform instanceof OraclePlatform;
    }

    public function up(Schema $schema): void
    {
        $companies = $schema->getTable('companies');

        if (! $companies->hasColumn('week_start')) {
            $companies->addColumn('week_start', Types::STRING, ['length' => 16, 'notnull' => false]);
        }

        $memberships = $schema->getTable('user_company');

        if (! $memberships->hasColumn('role')) {
            $memberships->addColumn('role', Types::STRING, ['length' => 64, 'default' => 'member']);
        }

        if (! $memberships->hasColumn('deactivated_at')) {
            $memberships->addColumn('deactivated_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        }

        if (! $schema->hasTable(self::INVITATION)) {
            $table = $schema->createTable(self::INVITATION);

            $table->addColumn('id', UlidType::NAME);
            $table->addColumn('created_at', Types::DATETIME_IMMUTABLE);
            $table->addColumn('accepted_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
            $table->addColumn('revoked_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
            $table->addColumn('expired_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
            $table->addColumn('email', Types::STRING, ['length' => 255]);
            $table->addColumn('role', Types::STRING, ['length' => 64]);
            $table->addColumn('token_hash', Types::STRING, ['length' => 64]);
            $table->addColumn('expires_at', Types::DATETIME_IMMUTABLE);
            $table->addColumn('tenant_id', UlidType::NAME);
            $table->addColumn('invited_by_id', UlidType::NAME, ['notnull' => false]);

            $table->setPrimaryKey(['id']);
            $table->addIndex(['tenant_id']);
            $table->addIndex(['invited_by_id']);
            $table->addIndex(['tenant_id', 'email'], 'idx_invitation_tenant_email');
            $table->addUniqueIndex(['token_hash'], 'uniq_invitation_token_hash');
            $table->addForeignKeyConstraint('companies', ['tenant_id'], ['id'], ['onDelete' => 'CASCADE']);
            $table->addForeignKeyConstraint('users', ['invited_by_id'], ['id'], ['onDelete' => 'SET NULL']);
        }

        if (! $schema->hasTable(self::REMINDER)) {
            $table = $schema->createTable(self::REMINDER);

            $table->addColumn('invitation_id', UlidType::NAME);
            $table->addColumn('expires_at', Types::DATETIME_IMMUTABLE);

            $table->setPrimaryKey(['invitation_id']);
            $table->addForeignKeyConstraint(self::INVITATION, ['invitation_id'], ['id'], ['onDelete' => 'CASCADE']);
        }
    }

    public function down(Schema $schema): void
    {
        foreach ([self::REMINDER, self::INVITATION] as $name) {
            if ($schema->hasTable($name)) {
                $schema->dropTable($name);
            }
        }

        foreach (['user_company' => ['role', 'deactivated_at'], 'companies' => ['week_start']] as $name => $columns) {
            $table = $schema->getTable($name);

            foreach ($columns as $column) {
                if ($table->hasColumn($column)) {
                    $table->dropColumn($column);
                }
            }
        }
    }
}
