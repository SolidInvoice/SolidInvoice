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
use Doctrine\Migrations\Exception\IrreversibleMigration;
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

    /**
     * @throws Exception
     * @throws JsonException
     */
    public function up(Schema $schema): void
    {
        $this->addSql(
            'UPDATE app_config SET field_type = ? WHERE setting_key = ? AND field_type = ?',
            [InvoiceTemplateType::class, self::SETTING_KEY, self::SAAS_FIELD_TYPE],
        );

        $formOptions = json_encode(['feature_gated' => 'custom_templates'], JSON_THROW_ON_ERROR);

        // Reading here is dry-run safe; the inserts go through addSql() so --dry-run only prints them.
        $companyIds = $this->connection->fetchFirstColumn(
            'SELECT c.id FROM companies c WHERE NOT EXISTS (SELECT 1 FROM app_config a WHERE a.company_id = c.id AND a.setting_key = ?)',
            [self::SETTING_KEY],
        );

        foreach ($companyIds as $companyId) {
            $this->addSql(
                'INSERT INTO app_config (id, company_id, setting_key, setting_value, description, field_type, form_options, default_value) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [new Ulid(), $companyId, self::SETTING_KEY, 'default', 'settings.description.design.template', InvoiceTemplateType::class, $formOptions, 'default'],
                // Unqualified, both ids bind as text and PostgreSQL rejects the raw ULID bytes as invalid UTF-8.
                [UlidType::NAME, UlidType::NAME],
            );
        }
    }

    public function down(Schema $schema): void
    {
        // up() gives the rows it inserts the same field_type it moves the SaaS rows to, so they
        // can't be told apart: a DELETE would drop SaaS companies' chosen template, and leaving the
        // rows would point the older code at a form type it doesn't have.
        throw new IrreversibleMigration(
            'The design/template rows this migration adds cannot be told apart from the ones SaaS companies already had. Restore from backup.'
        );
    }
}
