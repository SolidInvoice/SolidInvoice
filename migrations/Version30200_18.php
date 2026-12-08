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
use Doctrine\DBAL\Schema\Table;
use Doctrine\Migrations\AbstractMigration;

/**
 * The platform's tenant filter adds company_id to every query on a company's data, so the
 * platform makes company_id the first column of every index and unique constraint of those
 * tables. Unique constraints are then per company too, as they already were.
 */
final class Version30200_18 extends AbstractMigration
{
    /**
     * Per table: [old name, old columns, new name, new columns, unique]. A null old name is an
     * index that is only added (and only dropped on the way down).
     *
     * @var array<string, list<array{?string, list<string>, string, list<string>, bool}>>
     */
    private const array INDEXES = [
        'clients' => [
            ['UNIQ_C82E745E237E06979B1AD6', ['name', 'company_id'], 'UNIQ_C82E74979B1AD65E237E06', ['company_id', 'name'], true],
        ],
        'contacts' => [
            ['IDX_33401573E7927C74', ['email'], 'IDX_33401573979B1AD6E7927C74', ['company_id', 'email'], false],
        ],
        'export_jobs' => [
            ['IDX_8E225B2E18C491A5', ['requested_by'], 'IDX_8E225B2E979B1AD618C491A5', ['company_id', 'requested_by'], false],
            ['IDX_8E225B2E7B00651C', ['status'], 'IDX_8E225B2E979B1AD67B00651C', ['company_id', 'status'], false],
        ],
        'custom_field_value' => [
            ['uq_cfv_field_record', ['field_id', 'target_id'], 'uq_cfv_field_record', ['company_id', 'field_id', 'target_id'], true],
            [null, [], 'idx_cfv_field', ['company_id', 'field_id'], false],
        ],
        'invoices' => [
            ['IDX_6A2F2F95DB805178', ['quote_id'], 'IDX_6A2F2F95979B1AD6DB805178', ['company_id', 'quote_id'], false],
            ['idx_invoice_reminder_scan', ['due', 'status'], 'idx_invoice_reminder_scan', ['company_id', 'due', 'status'], false],
        ],
        'mcp_consent_grant' => [
            ['uniq_consent_grant', ['client_id', 'user_id', 'company_id'], 'uniq_consent_grant', ['company_id', 'client_id', 'user_id'], true],
        ],
        'notification_transport_setting' => [
            ['unique_name_user', ['name', 'company_id', 'user_id'], 'unique_name_user', ['company_id', 'name', 'user_id'], true],
        ],
        'quotes' => [
            ['idx_quote_expiry_scan', ['due', 'status'], 'idx_quote_expiry_scan', ['company_id', 'due', 'status'], false],
        ],
        'app_config' => [
            ['UNIQ_318942FC5FA1E697979B1AD6', ['setting_key', 'company_id'], 'UNIQ_318942FC979B1AD65FA1E697', ['company_id', 'setting_key'], true],
        ],
    ];

    public function getDescription(): string
    {
        return 'Make company_id the leading column of every index of a company\'s tables';
    }

    public function isTransactional(): bool
    {
        // MySQL and MariaDB commit implicitly on DDL. AbstractMySQLPlatform, because
        // MariaDBPlatform is a sibling of MySQLPlatform rather than a subclass.
        return ! $this->platform instanceof AbstractMySQLPlatform && ! $this->platform instanceof OraclePlatform;
    }

    public function up(Schema $schema): void
    {
        foreach (self::INDEXES as $tableName => $indexes) {
            foreach ($indexes as [$oldName, , $newName, $newColumns, $unique]) {
                $this->replace($schema->getTable($tableName), $oldName, $newName, $newColumns, $unique);
            }
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::INDEXES as $tableName => $indexes) {
            foreach ($indexes as [$oldName, $oldColumns, $newName, , $unique]) {
                $this->replace($schema->getTable($tableName), $newName, $oldName, $oldColumns, $unique);
            }
        }
    }

    /**
     * @param list<string> $columns
     */
    private function replace(Table $table, ?string $from, ?string $to, array $columns, bool $unique): void
    {
        if ($from !== null && $table->hasIndex($from)) {
            $table->dropIndex($from);
        }

        if ($to === null || $table->hasIndex($to)) {
            return;
        }

        if ($unique) {
            $table->addUniqueIndex($columns, $to);
        } else {
            $table->addIndex($columns, $to);
        }
    }
}
