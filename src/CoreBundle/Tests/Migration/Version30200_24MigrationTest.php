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

use Doctrine\DBAL\Connection;
use DoctrineMigrations\Version30200_22;
use DoctrineMigrations\Version30200_24;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Uid\Ulid;

#[CoversNothing]
final class Version30200_24MigrationTest extends MigrationIsIdempotentAcrossLineagesTestCase
{
    protected static function migrationClass(): string
    {
        return Version30200_24::class;
    }

    protected static function predecessorVersion(): string
    {
        return Version30200_22::class;
    }

    protected static function resolvedDriftFragments(): array
    {
        return ['platform_tenant_invitation', 'invitation_reminders', 'user_company', 'week_start'];
    }

    protected function seedUpgradedLineage(Connection $connection): void
    {
        [$user, $company] = [new Ulid(), new Ulid()];
        $now = '2026-01-01 00:00:00';

        $this->insertRow($connection, 'users', ['id' => $user, 'email' => 'owner@example.com', 'password' => 'x', 'enabled' => true, 'verified' => true, 'roles' => '[]', 'created' => $now, 'updated' => $now]);
        $this->insertRow($connection, 'companies', ['id' => $company, 'name' => 'Acme', 'owner_id' => $user, 'enabled' => true, 'created' => $now, 'updated' => $now]);
        $this->insertRow($connection, 'user_company', ['id' => new Ulid(), 'user_id' => $user, 'company_id' => $company, 'created_at' => $now]);
        $this->insertRow($connection, 'user_invitations', ['id' => new Ulid(), 'company_id' => $company, 'invited_by_id' => $user, 'email' => 'Open@example.com', 'status' => 'pending', 'created' => $now, 'expiresAt' => '2099-01-01 00:00:00']);
    }

    protected function assertUpgradedLineageSurvived(Connection $connection): void
    {
        self::assertSame(['owner'], $connection->fetchFirstColumn('SELECT role FROM user_company'));
        self::assertSame([['email' => 'open@example.com', 'role' => 'member']], $connection->fetchAllAssociative('SELECT email, role FROM platform_tenant_invitation'));
    }
}
