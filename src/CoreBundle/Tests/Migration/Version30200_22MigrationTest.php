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
use DoctrineMigrations\Version30200_18;
use DoctrineMigrations\Version30200_22;
use Symfony\Component\Uid\Ulid;

final class Version30200_22MigrationTest extends MigrationIsIdempotentAcrossLineagesTestCase
{
    protected static function migrationClass(): string
    {
        return Version30200_22::class;
    }

    protected static function predecessorVersion(): string
    {
        // Not 20: 19 encrypts the seeded row as its company, which must work before companies.timezone exists.
        return Version30200_18::class;
    }

    protected static function resolvedDriftFragments(): array
    {
        return ['timezone', 'locale VARCHAR(16)', 'preferences JSON'];
    }

    protected function seedUpgradedLineage(Connection $connection): void
    {
        $company = new Ulid();
        $now = '2026-01-01 00:00:00';

        $this->insertRow($connection, 'companies', ['id' => $company, 'name' => 'Acme', 'enabled' => true, 'created' => $now, 'updated' => $now]);
        $this->insertRow($connection, 'notification_transport_setting', ['id' => new Ulid(), 'company_id' => $company, 'name' => 'Slack', 'transport' => 'slack', 'settings' => '{"token":"plain-text-secret"}']);
    }

    protected function assertUpgradedLineageSurvived(Connection $connection): void
    {
        $settings = $connection->fetchOne('SELECT settings FROM notification_transport_setting');

        // PostgreSQL returns a stream.
        $settings = is_resource($settings) ? stream_get_contents($settings) : $settings;
        self::assertIsString($settings);
        self::assertNotSame('', $settings);
        self::assertStringNotContainsString('plain-text-secret', $settings);
    }
}
