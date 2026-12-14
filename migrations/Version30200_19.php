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

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\LoggerInterface;
use SolidInvoice\NotificationBundle\Entity\TransportSetting;
use SolidInvoice\SettingsBundle\Entity\Setting;
use SolidInvoice\UserBundle\Entity\ApiTokenHistory;
use SolidWorx\Platform\PlatformBundle\Kms\ColumnEncrypter;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\KeyManagement\Bridge\DoctrineDbal\DataKeyStore;
use function array_map;
use function implode;
use function sprintf;

/**
 * Encrypts secrets and personal data under each company's data key:
 *
 *  - notification_transport_setting.settings (SMTP passwords, API tokens)
 *  - api_token_history.ip
 *  - app_config secret settings (Setting::SECRET_KEYS, e.g. the mail provider credentials)
 *
 * Each plaintext value is copied, encrypted, into a new binary column here; Version30200_20 then
 * drops the plaintext columns and gives the encrypted ones their names. Secret settings keep their
 * row: their value moves to app_config.secret_value and Version30200_20 clears setting_value.
 * The KMS master key must exist first: the FrankenPHP binary runs
 * platform:kms:generate-key --if-missing before migrating.
 *
 * A service (see config/services.php), so it receives the encrypter.
 */
final class Version30200_19 extends AbstractMigration
{
    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        private readonly ColumnEncrypter $columns,
        #[Autowire(service: 'key_management.store')]
        private readonly DataKeyStore $dataKeys,
    ) {
        parent::__construct($connection, $logger);
    }

    public function getDescription(): string
    {
        return 'Encrypt transport settings, API token IPs and secret settings under each company\'s data key';
    }

    public function isTransactional(): bool
    {
        // MySQL and MariaDB commit implicitly on DDL. AbstractMySQLPlatform, because
        // MariaDBPlatform is a sibling of MySQLPlatform rather than a subclass.
        return ! $this->platform instanceof AbstractMySQLPlatform && ! $this->platform instanceof OraclePlatform;
    }

    public function up(Schema $schema): void
    {
        if (! $schema->hasTable(DataKeyStore::DEFAULT_TABLE)) {
            foreach ($this->dataKeys->configureSchema(new Schema(), static fn (): bool => true)->toSql($this->platform) as $sql) {
                $this->addSql($sql);
            }
        }

        // Guarded so the migration can run again after postUp failed: MySQL commits the DDL regardless.
        foreach ([TransportSetting::TABLE_NAME => 'settings_encrypted', ApiTokenHistory::TABLE_NAME => 'ip_encrypted', Setting::TABLE_NAME => 'secret_value'] as $table => $column) {
            if (! $schema->getTable($table)->hasColumn($column)) {
                $schema->getTable($table)->addColumn($column, Types::BLOB, ['notnull' => false]);
            }
        }
    }

    /**
     * Runs once the columns exist. Each row is encrypted as the company it belongs to, since the
     * platform refuses to encrypt company data without its company.
     */
    public function postUp(Schema $schema): void
    {
        $json = Type::getType(Types::JSON);

        $this->encryptRows(
            sprintf('SELECT id, company_id, settings AS plaintext FROM %s WHERE settings_encrypted IS NULL', TransportSetting::TABLE_NAME),
            TransportSetting::TABLE_NAME,
            'settings_encrypted',
            TransportSetting::class,
            'settings',
            fn (mixed $value): mixed => $json->convertToPHPValue($value, $this->platform),
        );

        $this->encryptRows(
            sprintf('SELECT id, company_id, ip AS plaintext FROM %s WHERE ip_encrypted IS NULL', ApiTokenHistory::TABLE_NAME),
            ApiTokenHistory::TABLE_NAME,
            'ip_encrypted',
            ApiTokenHistory::class,
            'ip',
        );

        $this->encryptRows(
            sprintf(
                'SELECT id, company_id, setting_value AS plaintext FROM %s WHERE setting_key IN (%s) AND setting_value IS NOT NULL AND secret_value IS NULL',
                Setting::TABLE_NAME,
                implode(', ', array_map($this->connection->quote(...), Setting::SECRET_KEYS)),
            ),
            Setting::TABLE_NAME,
            'secret_value',
            Setting::class,
            'secretValue',
        );
    }

    public function down(Schema $schema): void
    {
        $schema->getTable(TransportSetting::TABLE_NAME)->dropColumn('settings_encrypted');
        $schema->getTable(ApiTokenHistory::TABLE_NAME)->dropColumn('ip_encrypted');
        $schema->getTable(Setting::TABLE_NAME)->dropColumn('secret_value');
    }

    /**
     * @param class-string $class
     * @param (callable(mixed): mixed)|null $decode turns the stored plaintext into the field's PHP value
     */
    private function encryptRows(string $select, string $table, string $target, string $class, string $field, ?callable $decode = null): void
    {
        $ulid = Type::getType(UlidType::NAME);

        foreach ($this->connection->fetchAllAssociative($select) as $row) {
            $encrypted = $this->columns->encrypt(
                $class,
                $field,
                null === $decode ? $row['plaintext'] : $decode($row['plaintext']),
                $ulid->convertToPHPValue($row['company_id'], $this->platform),
            );

            $this->connection->update($table, [$target => $encrypted], ['id' => $row['id']], [$target => ParameterType::BINARY]);
        }
    }
}
