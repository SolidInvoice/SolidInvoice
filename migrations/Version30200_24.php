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

use Carbon\CarbonImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

final class Version30200_24 extends AbstractMigration
{
    private const string OLD_INVITATIONS = 'user_invitations';

    public function getDescription(): string
    {
        return "Give every company an owner, move open invitations to the platform's table and drop user_invitations";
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
        $this->assignOwners();

        if ($schema->hasTable(self::OLD_INVITATIONS)) {
            $this->copyOpenInvitations();

            // Dropped after the statements above: addSql() runs before the schema changes.
            $schema->dropTable(self::OLD_INVITATIONS);
        }
    }

    public function down(Schema $schema): void
    {
        // The roles go with their column in 30200_23; the invitations are not copied back.
        if ($schema->hasTable(self::OLD_INVITATIONS)) {
            return;
        }

        $table = $schema->createTable(self::OLD_INVITATIONS);
        $table->addColumn('id', UlidType::NAME);
        $table->addColumn('company_id', UlidType::NAME);
        $table->addColumn('invited_by_id', UlidType::NAME);
        $table->addColumn('email', Types::STRING, ['length' => 255]);
        $table->addColumn('status', Types::STRING, ['length' => 255]);
        $table->addColumn('created', Types::DATETIMETZ_IMMUTABLE);
        $table->addColumn('expiresAt', Types::DATETIMETZ_IMMUTABLE, ['notnull' => false]);
        $table->addColumn('reminderSentAt', Types::DATETIMETZ_IMMUTABLE, ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['company_id']);
        $table->addIndex(['invited_by_id']);
        $table->addForeignKeyConstraint('companies', ['company_id'], ['id']);
        $table->addForeignKeyConstraint('users', ['invited_by_id'], ['id']);
    }

    /**
     * The company's owner, or its longest-standing user when that is not one of its members.
     *
     * @throws Exception
     */
    private function assignOwners(): void
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT uc.id, uc.role, uc.company_id, uc.user_id, c.owner_id FROM user_company uc'
            . ' INNER JOIN companies c ON c.id = uc.company_id INNER JOIN users u ON u.id = uc.user_id'
            . ' ORDER BY u.created ASC, u.id ASC',
        );

        $owned = [];
        $memberships = [];

        foreach ($rows as $row) {
            $company = (string) $this->ulid($row['company_id']);

            if ($row['role'] === 'owner') {
                $owned[$company] = true;
            } elseif (! isset($memberships[$company]) || $row['user_id'] === $row['owner_id']) {
                $memberships[$company] = $this->ulid($row['id']);
            }
        }

        foreach (array_diff_key($memberships, $owned) as $membership) {
            $this->addSql('UPDATE user_company SET role = ? WHERE id = ?', ['owner', $membership], [Types::STRING, UlidType::NAME]);
        }
    }

    /**
     * The links already emailed cannot be carried over, because the platform only stores a hash of its own
     * tokens. The invitations keep their seat and expiry, and sending one again emails a working link.
     *
     * @throws Exception
     */
    private function copyOpenInvitations(): void
    {
        $now = CarbonImmutable::now();
        $seen = [];

        // MySQL and MariaDB do not roll back: an attempt that was interrupted has copied some already.
        $copied = array_map(
            fn (mixed $id): string => (string) $this->ulid($id),
            $this->connection->fetchFirstColumn('SELECT id FROM platform_tenant_invitation'),
        );

        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, company_id, invited_by_id, email, created AS created_at, expiresAt AS expires_at FROM ' . self::OLD_INVITATIONS
            . ' WHERE status = ? ORDER BY created DESC',
            ['pending'],
        );

        foreach ($rows as $row) {
            $expiresAt = $this->connection->convertToPHPValue($row['expires_at'], Types::DATETIMETZ_IMMUTABLE)
                ?? $now->modify('+7 days');
            $email = mb_strtolower(trim((string) $row['email']));
            $company = $this->ulid($row['company_id']);

            // The platform allows one open invitation per address and company.
            if ($expiresAt <= $now || isset($seen[$company . ':' . $email])) {
                continue;
            }

            $seen[$company . ':' . $email] = true;

            if (in_array((string) $this->ulid($row['id']), $copied, true)) {
                continue;
            }

            $this->addSql(
                'INSERT INTO platform_tenant_invitation (id, tenant_id, invited_by_id, email, role, token_hash, created_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $this->ulid($row['id']),
                    $company,
                    $this->ulid($row['invited_by_id']),
                    $email,
                    'member',
                    // No token has this hash, so no link opens it.
                    bin2hex(random_bytes(32)),
                    $this->connection->convertToPHPValue($row['created_at'], Types::DATETIMETZ_IMMUTABLE),
                    $expiresAt,
                ],
                [UlidType::NAME, UlidType::NAME, UlidType::NAME, Types::STRING, Types::STRING, Types::STRING, Types::DATETIME_IMMUTABLE, Types::DATETIME_IMMUTABLE],
            );
        }
    }

    /**
     * Keys read back as bytes on MySQL and SQLite, and as uuid strings on PostgreSQL; Ulid takes both.
     */
    private function ulid(mixed $value): Ulid
    {
        return Ulid::fromString((string) $value);
    }
}
