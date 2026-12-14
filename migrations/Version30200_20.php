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
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\Comparator;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Exception\TypesException;
use Doctrine\Migrations\AbstractMigration;
use SolidInvoice\NotificationBundle\Entity\TransportSetting;
use SolidInvoice\SettingsBundle\Entity\Setting;
use SolidInvoice\UserBundle\Entity\ApiTokenHistory;
use function array_map;
use function array_merge;
use function implode;
use function sprintf;

/**
 * Replaces the plaintext columns with the encrypted copies Version30200_19 made, and clears the
 * plaintext of secret settings (their value now lives in app_config.secret_value).
 *
 * The SQL is generated here rather than by editing $schema: dropping "settings" and renaming
 * "settings_encrypted" to "settings" in one diff looks to the comparator like a change to
 * "settings" and a dropped "settings_encrypted", which keeps the plaintext and drops the
 * ciphertext. One diff per step leaves nothing to misread, and each platform renders it its own way
 * (CHANGE on MySQL, RENAME COLUMN on PostgreSQL, a table copy on SQLite).
 */
final class Version30200_20 extends AbstractMigration
{
    /**
     * Table => plaintext column replaced by "<column>_encrypted".
     */
    private const array REPLACED = [
        TransportSetting::TABLE_NAME => 'settings',
        ApiTokenHistory::TABLE_NAME => 'ip',
    ];

    public function getDescription(): string
    {
        return 'Drop the plaintext transport settings, API token IPs and secret settings in favour of the encrypted ones';
    }

    public function isTransactional(): bool
    {
        return ! $this->platform instanceof AbstractMySQLPlatform && ! $this->platform instanceof OraclePlatform;
    }

    public function up(Schema $schema): void
    {
        $secretKeys = implode(', ', array_map($this->connection->quote(...), Setting::SECRET_KEYS));

        // Never drop plaintext that has no encrypted copy.
        $missing = [
            sprintf('SELECT COUNT(*) FROM %s WHERE setting_key IN (%s) AND setting_value IS NOT NULL AND secret_value IS NULL', Setting::TABLE_NAME, $secretKeys),
        ];

        foreach (self::REPLACED as $table => $column) {
            $missing[] = sprintf('SELECT COUNT(*) FROM %s WHERE %s_encrypted IS NULL', $table, $column);
        }

        foreach ($missing as $sql) {
            $count = (int) $this->connection->fetchOne($sql);
            $this->abortIf($count > 0, sprintf('%d rows have no encrypted copy (%s); run Version30200_19 again before dropping the plaintext.', $count, $sql));
        }

        $comparator = $this->connection->createSchemaManager()->createComparator();

        foreach (self::REPLACED as $table => $column) {
            foreach (self::replacePlaintext($schema->getTable($table), $column, $comparator, $this->platform) as $sql) {
                $this->addSql($sql);
            }
        }

        $this->addSql(sprintf('UPDATE %s SET setting_value = NULL WHERE setting_key IN (%s)', Setting::TABLE_NAME, $secretKeys));
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The plaintext values cannot be restored from the encrypted ones by a migration.');
    }

    /**
     * @return list<string>
     * @throws TypesException
     */
    private static function replacePlaintext(Table $table, string $column, Comparator $comparator, AbstractPlatform $platform): array
    {
        $encrypted = $column . '_encrypted';

        $withoutPlaintext = $table->edit()->dropColumnByUnquotedName($column)->create();

        // Same definition under a new name, so the comparator reports a rename.
        $renamed = $withoutPlaintext->edit()
            ->dropColumnByUnquotedName($encrypted)
            ->addColumn($withoutPlaintext->getColumn($encrypted)->edit()->setUnquotedName($column)->create())
            ->create();

        $required = $renamed->edit()
            ->modifyColumnByUnquotedName($column, static function (ColumnEditor $editor): void {
                $editor->setNotNull(true);
            })
            ->create();

        return array_merge(
            $platform->getAlterTableSQL($comparator->compareTables($table, $withoutPlaintext)),
            $platform->getAlterTableSQL($comparator->compareTables($withoutPlaintext, $renamed)),
            $platform->getAlterTableSQL($comparator->compareTables($renamed, $required)),
        );
    }
}
