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
use SolidInvoice\CoreBundle\Form\Type\InvoiceTemplateType;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function json_encode;

final class Version30200_14 extends AbstractMigration
{
    private const string SETTING_KEY = 'design/template';

    private const string SAAS_FIELD_TYPE = 'SolidInvoice\SaasBundle\Form\Type\InvoiceTemplateType';

    public function getDescription(): string
    {
        return 'Give every company the design/template setting; the picker is no longer SaaS-only';
    }

    public function isTransactional(): bool
    {
        // MySQL and MariaDB commit implicitly on DDL. AbstractMySQLPlatform, because
        // MariaDBPlatform is a sibling of MySQLPlatform rather than a subclass.
        return ! $this->platform instanceof AbstractMySQLPlatform && ! $this->platform instanceof OraclePlatform;
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'UPDATE app_config SET field_type = ? WHERE setting_key = ? AND field_type = ?',
            [InvoiceTemplateType::class, self::SETTING_KEY, self::SAAS_FIELD_TYPE],
        );
    }

    /**
     * @throws Exception
     * @throws JsonException
     */
    public function postUp(Schema $schema): void
    {
        $formOptions = json_encode(['feature_gated' => 'custom_templates'], JSON_THROW_ON_ERROR);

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
                    'setting_value' => 'default',
                    'description' => 'settings.description.design.template',
                    'field_type' => InvoiceTemplateType::class,
                    'form_options' => $formOptions,
                    'default_value' => 'default',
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

    public function down(Schema $schema): void
    {
        // Intentionally empty: SaaS companies already had these rows.
    }
}
