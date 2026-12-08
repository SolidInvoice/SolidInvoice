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

use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

final class Version30200_16 extends AbstractMigration
{
    private const string TABLE = 'user_company';

    private const string UNIQUE_INDEX = 'uniq_user_company';

    public function getDescription(): string
    {
        return 'Fill user_company.id and created_at, and make id the primary key';
    }

    public function isTransactional(): bool
    {
        // MySQL and MariaDB commit implicitly on DDL. AbstractMySQLPlatform, because
        // MariaDBPlatform is a sibling of MySQLPlatform rather than a subclass.
        return ! $this->platform instanceof AbstractMySQLPlatform && ! $this->platform instanceof OraclePlatform;
    }

    /**
     * @throws Exception
     */
    public function up(Schema $schema): void
    {
        $now = new DateTimeImmutable();

        // Reading here is dry-run safe; the updates go through addSql(), which runs them before
        // the schema changes below, so every row has an id before it becomes the primary key.
        $rows = $this->connection->fetchAllAssociative(
            'SELECT user_id, company_id FROM ' . self::TABLE . ' WHERE id IS NULL',
        );

        foreach ($rows as $row) {
            $this->addSql(
                'UPDATE ' . self::TABLE . ' SET id = ?, created_at = ? WHERE user_id = ? AND company_id = ?',
                // The keys read back as bytes on MySQL and as uuid strings on PostgreSQL; Ulid takes both.
                [new Ulid(), $now, Ulid::fromString($row['user_id']), Ulid::fromString($row['company_id'])],
                [UlidType::NAME, Types::DATETIME_IMMUTABLE, UlidType::NAME, UlidType::NAME],
            );
        }

        $table = $schema->getTable(self::TABLE);

        $table->modifyColumn('id', ['notnull' => true]);
        $table->modifyColumn('created_at', ['notnull' => true]);

        if ($table->getPrimaryKey()?->getColumns() !== ['id']) {
            $table->dropPrimaryKey();
            $table->setPrimaryKey(['id']);
        }

        if (! $table->hasIndex(self::UNIQUE_INDEX)) {
            $table->addUniqueIndex(['user_id', 'company_id'], self::UNIQUE_INDEX);
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable(self::TABLE);

        if ($table->hasIndex(self::UNIQUE_INDEX)) {
            $table->dropIndex(self::UNIQUE_INDEX);
        }

        if ($table->getPrimaryKey()?->getColumns() !== ['user_id', 'company_id']) {
            $table->dropPrimaryKey();
            $table->setPrimaryKey(['user_id', 'company_id']);
        }

        $table->modifyColumn('id', ['notnull' => false]);
        $table->modifyColumn('created_at', ['notnull' => false]);
    }
}
