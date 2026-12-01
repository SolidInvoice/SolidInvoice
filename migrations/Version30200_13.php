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

use const JSON_THROW_ON_ERROR;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use JsonException;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Uid\Ulid;
use function json_encode;

final class Version30200_13 extends AbstractMigration
{
    private const string SETTING_KEY = 'system/general/hide_powered_by';

    public function getDescription(): string
    {
        return 'Remove the hide_powered_by setting; branding now follows the custom_branding feature only';
    }

    public function isTransactional(): bool
    {
        // MySQL and MariaDB commit implicitly on DDL. AbstractMySQLPlatform, because
        // MariaDBPlatform is a sibling of MySQLPlatform rather than a subclass.
        return ! $this->platform instanceof AbstractMySQLPlatform && ! $this->platform instanceof OraclePlatform;
    }

    public function up(Schema $schema): void
    {
        // Data-only migration: see postUp().
    }

    /**
     * @throws Exception
     */
    public function postUp(Schema $schema): void
    {
        $this->connection->delete('app_config', ['setting_key' => self::SETTING_KEY]);
    }

    public function down(Schema $schema): void
    {
        // Data-only migration: see postDown().
    }

    /**
     * @throws Exception
     * @throws JsonException
     */
    public function postDown(Schema $schema): void
    {
        $formOptions = json_encode(['feature_gated' => 'custom_branding'], JSON_THROW_ON_ERROR);

        foreach ($this->connection->fetchFirstColumn('SELECT id FROM companies') as $companyId) {
            $exists = $this->connection->fetchOne(
                'SELECT 1 FROM app_config WHERE company_id = ? AND setting_key = ?',
                [$companyId, self::SETTING_KEY]
            );

            if ($exists !== false) {
                continue;
            }

            $this->connection->insert(
                'app_config',
                [
                    'id' => new Ulid(),
                    'company_id' => $companyId,
                    'setting_key' => self::SETTING_KEY,
                    'setting_value' => '0',
                    'description' => 'settings.description.system.general.hide_powered_by',
                    'field_type' => CheckboxType::class,
                    'form_options' => $formOptions,
                    'default_value' => '0',
                ],
                [
                    // Unqualified, both columns bind as text and PostgreSQL rejects the raw
                    // ULID bytes as invalid UTF-8.
                    'id' => UlidType::NAME,
                    'company_id' => UlidType::NAME,
                ]
            );
        }
    }
}
