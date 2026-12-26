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

use Carbon\Carbon;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use DoctrineMigrations\Version30200_23;
use DoctrineMigrations\Version30200_24;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[CoversNothing]
final class Version30200_24Test extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        $schema = new Schema();

        foreach ([
            'users' => [['created', Types::DATETIME_IMMUTABLE]],
            'companies' => [['owner_id', UlidType::NAME]],
            'user_company' => [['user_id', UlidType::NAME], ['company_id', UlidType::NAME]],
            'user_invitations' => [
                ['company_id', UlidType::NAME],
                ['invited_by_id', UlidType::NAME],
                ['email', Types::STRING],
                ['status', Types::STRING],
                ['created', Types::DATETIMETZ_IMMUTABLE],
                ['expiresAt', Types::DATETIMETZ_IMMUTABLE],
                ['reminderSentAt', Types::DATETIMETZ_IMMUTABLE],
            ],
        ] as $name => $columns) {
            $table = $schema->createTable($name);
            $table->addColumn('id', UlidType::NAME);
            $table->setPrimaryKey(['id']);

            foreach ($columns as [$column, $type]) {
                $table->addColumn($column, $type, ['notnull' => false]);
            }
        }

        foreach ($schema->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    public function testEveryCompanyGetsOneOwnerAndOpenInvitationsAreKept(): void
    {
        [$older, $newer] = [new Ulid(), new Ulid()];
        $this->insert('users', ['id' => $older, 'created' => '2020-01-01 00:00:00']);
        $this->insert('users', ['id' => $newer, 'created' => '2024-01-01 00:00:00']);

        [$withOwner, $withoutOwner] = [new Ulid(), new Ulid()];
        $this->insert('companies', ['id' => $withOwner, 'owner_id' => $newer]);
        $this->insert('companies', ['id' => $withoutOwner]);

        foreach ([$withOwner, $withoutOwner] as $company) {
            foreach ([$older, $newer] as $user) {
                $this->insert('user_company', ['id' => new Ulid(), 'user_id' => $user, 'company_id' => $company]);
            }
        }

        foreach ([
            ['Open@Example.com', 'pending', '+3 days'],
            ['open@example.com', 'pending', '+2 days'],
            ['past@example.com', 'pending', '-1 day'],
            ['expired@example.com', 'expired', '+3 days'],
        ] as $i => [$email, $status, $expires]) {
            $this->insert('user_invitations', [
                'id' => new Ulid(),
                'company_id' => $withOwner,
                'invited_by_id' => $newer,
                'email' => $email,
                'status' => $status,
                'created' => Carbon::createFromTimestamp(Carbon::now()->getTimestamp() - $i)->format('Y-m-d H:i:s'),
                'expiresAt' => Carbon::createFromTimestamp((int) Carbon::parse($expires)->getTimestamp())->format('Y-m-d H:i:s'),
            ]);
        }

        $this->migrate(new Version30200_23($this->connection, new NullLogger()));
        $this->migrate(new Version30200_24($this->connection, new NullLogger()));

        self::assertSame([$newer->toBinary()], $this->ownersOf($withOwner));
        self::assertSame([$older->toBinary()], $this->ownersOf($withoutOwner));
        self::assertSame(
            [['email' => 'open@example.com', 'role' => 'member', 'accepted_at' => null, 'revoked_at' => null]],
            $this->connection->fetchAllAssociative('SELECT email, role, accepted_at, revoked_at FROM platform_tenant_invitation'),
        );
        self::assertFalse($this->connection->createSchemaManager()->tableExists('user_invitations'));

        self::assertSame([], $this->sql(new Version30200_24($this->connection, new NullLogger())));
    }

    /**
     * MySQL and MariaDB keep what an interrupted attempt already did, with the old table still there.
     */
    public function testARetryCopiesOnlyWhatIsMissing(): void
    {
        [$user, $company, $copied, $missing] = [new Ulid(), new Ulid(), new Ulid(), new Ulid()];
        $now = '2026-01-01 00:00:00';
        $expires = '2099-01-01 00:00:00';
        $this->insert('users', ['id' => $user, 'created' => $now]);
        $this->insert('companies', ['id' => $company, 'owner_id' => $user]);

        foreach (['copied@example.com' => $copied, 'missing@example.com' => $missing] as $email => $id) {
            $this->insert('user_invitations', ['id' => $id, 'company_id' => $company, 'invited_by_id' => $user, 'email' => $email, 'status' => 'pending', 'created' => $now, 'expiresAt' => $expires]);
        }

        $this->migrate(new Version30200_23($this->connection, new NullLogger()));
        $this->insert('platform_tenant_invitation', ['id' => $copied, 'tenant_id' => $company, 'invited_by_id' => $user, 'email' => 'copied@example.com', 'role' => 'member', 'token_hash' => 'first attempt', 'created_at' => $now, 'expires_at' => $expires]);

        $this->migrate(new Version30200_24($this->connection, new NullLogger()));

        self::assertSame(
            ['copied@example.com', 'missing@example.com'],
            $this->connection->fetchFirstColumn('SELECT email FROM platform_tenant_invitation ORDER BY email'),
        );
        self::assertSame('first attempt', $this->connection->fetchOne("SELECT token_hash FROM platform_tenant_invitation WHERE email = 'copied@example.com'"));
        self::assertFalse($this->connection->createSchemaManager()->tableExists('user_invitations'));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function insert(string $table, array $row): void
    {
        $this->connection->insert($table, array_map(static fn (mixed $value): mixed => $value instanceof Ulid ? $value->toBinary() : $value, $row));
    }

    /**
     * @return list<mixed>
     */
    private function ownersOf(Ulid $company): array
    {
        return $this->connection->fetchFirstColumn("SELECT user_id FROM user_company WHERE role = 'owner' AND company_id = ?", [$company->toBinary()]);
    }

    private function migrate(Version30200_23 | Version30200_24 $migration): void
    {
        foreach ($this->sql($migration) as [$sql, $parameters, $types]) {
            $this->connection->executeStatement($sql, $parameters, $types);
        }
    }

    /**
     * What Doctrine Migrations runs: the addSql() statements first, then the schema changes.
     *
     * @return list<array{string, array<mixed>, array<mixed>}>
     */
    private function sql(Version30200_23 | Version30200_24 $migration): array
    {
        $schemaManager = $this->connection->createSchemaManager();
        $from = $schemaManager->introspectSchema();
        $to = clone $from;
        $migration->up($to);

        return [
            ...array_map(static fn ($query): array => [$query->getStatement(), $query->getParameters(), $query->getTypes()], $migration->getSql()),
            ...array_map(
                static fn (string $sql): array => [$sql, [], []],
                $this->connection->getDatabasePlatform()->getAlterSchemaSQL($schemaManager->createComparator()->compareSchemas($from, $to)),
            ),
        ];
    }
}
