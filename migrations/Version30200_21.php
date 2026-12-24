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

final class Version30200_21 extends AbstractMigration
{
    private const string NOTIFICATION = 'platform_notification';

    private const string DISMISSAL = 'platform_notification_dismissal';

    private const string SYNC_STATE = 'platform_notification_sync_state';

    public function getDescription(): string
    {
        return 'Add the tables of the platform notification center: notifications, per-user dismissals and the remote feed sync state';
    }

    public function isTransactional(): bool
    {
        // MySQL and MariaDB commit implicitly on DDL. AbstractMySQLPlatform, because
        // MariaDBPlatform is a sibling of MySQLPlatform rather than a subclass.
        return ! $this->platform instanceof AbstractMySQLPlatform && ! $this->platform instanceof OraclePlatform;
    }

    public function up(Schema $schema): void
    {
        // Not company_id: remote rows have no tenant, and the hosted console writes rows by these names.
        if (! $schema->hasTable(self::NOTIFICATION)) {
            $table = $schema->createTable(self::NOTIFICATION);

            $table->addColumn('id', UlidType::NAME);
            $table->addColumn('created_at', Types::DATETIME_IMMUTABLE);
            $table->addColumn('source', Types::STRING, ['length' => 16]);
            $table->addColumn('level', Types::STRING, ['length' => 16]);
            $table->addColumn('audience', Types::STRING, ['length' => 16]);
            $table->addColumn('title', Types::STRING, ['length' => 120]);
            $table->addColumn('body', Types::TEXT);
            $table->addColumn('published_at', Types::DATETIME_IMMUTABLE);
            $table->addColumn('remote_id', Types::STRING, ['length' => 255, 'notnull' => false]);
            $table->addColumn('tenant_id', UlidType::NAME, ['notnull' => false]);
            $table->addColumn('recipient_id', UlidType::NAME, ['notnull' => false]);
            $table->addColumn('kind', Types::STRING, ['length' => 255, 'notnull' => false]);
            $table->addColumn('expires_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);

            $table->setPrimaryKey(['id']);
            $table->addIndex(['tenant_id', 'published_at'], 'idx_notification_tenant_published');
            $table->addUniqueIndex(['remote_id', 'tenant_id'], 'uniq_notification_remote_tenant');
        }

        if (! $schema->hasTable(self::DISMISSAL)) {
            $table = $schema->createTable(self::DISMISSAL);

            $table->addColumn('notification_id', UlidType::NAME);
            $table->addColumn('user_id', UlidType::NAME);
            $table->addColumn('dismissed_at', Types::DATETIME_IMMUTABLE);

            $table->setPrimaryKey(['notification_id', 'user_id']);
            $table->addIndex(['notification_id']);
            $table->addForeignKeyConstraint(self::NOTIFICATION, ['notification_id'], ['id'], ['onDelete' => 'CASCADE']);
        }

        if (! $schema->hasTable(self::SYNC_STATE)) {
            $table = $schema->createTable(self::SYNC_STATE);

            $table->addColumn('id', Types::STRING, ['length' => 32]);
            $table->addColumn('last_issued_at', Types::INTEGER, ['notnull' => false]);

            $table->setPrimaryKey(['id']);
        }
    }

    public function down(Schema $schema): void
    {
        foreach ([self::DISMISSAL, self::SYNC_STATE, self::NOTIFICATION] as $name) {
            if ($schema->hasTable($name)) {
                $schema->dropTable($name);
            }
        }
    }
}
