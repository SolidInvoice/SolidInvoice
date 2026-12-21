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
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use SolidInvoice\CoreBundle\Entity\BillingTemplate;
use Symfony\Bridge\Doctrine\Types\UlidType;

final class Version30200_21 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store company-authored invoice and quote templates for browser, PDF and email output';
    }

    public function isTransactional(): bool
    {
        return ! $this->platform instanceof AbstractMySQLPlatform && ! $this->platform instanceof OraclePlatform;
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable(BillingTemplate::TABLE_NAME)) {
            return;
        }

        $table = $schema->createTable(BillingTemplate::TABLE_NAME);
        $table->addColumn('id', UlidType::NAME);
        $table->addColumn('company_id', UlidType::NAME);
        $table->addColumn('document_type', Types::STRING, ['length' => 16]);
        $table->addColumn('channel', Types::STRING, ['length' => 16]);
        $table->addColumn('name', Types::STRING, ['length' => 100]);
        $table->addColumn('content', Types::TEXT);
        $table->addColumn('active', Types::BOOLEAN, ['notnull' => false]);
        $table->addColumn('created', Types::DATETIME_IMMUTABLE);
        $table->addColumn('updated', Types::DATETIME_IMMUTABLE);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['company_id']);
        $table->addUniqueIndex(['company_id', 'document_type', 'channel', 'active'], 'uniq_billing_template_active');
        $table->addForeignKeyConstraint('companies', ['company_id'], ['id'], ['onDelete' => 'CASCADE']);
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable(BillingTemplate::TABLE_NAME)) {
            $schema->dropTable(BillingTemplate::TABLE_NAME);
        }
    }
}
