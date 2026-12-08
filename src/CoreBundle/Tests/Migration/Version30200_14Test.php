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
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Exception\IrreversibleMigration;
use DoctrineMigrations\Version30200_14;
use Psr\Log\NullLogger;
use SolidInvoice\CoreBundle\Form\Type\InvoiceTemplateType;
use SolidInvoice\CoreBundle\Templates\BillingTemplateResolver;
use SolidInvoice\CoreBundle\Test\Factory\CompanyFactory;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

/**
 * Runs against whichever engine the suite is on, so db-tests.yml covers MySQL, MariaDB and PostgreSQL.
 */
final class Version30200_14Test extends KernelTestCase
{
    use EnsureApplicationInstalled;

    private const string SAAS_FIELD_TYPE = 'SolidInvoice\SaasBundle\Form\Type\InvoiceTemplateType';

    public function testInsertsTheMissingRowAndKeepsExistingValues(): void
    {
        $other = CompanyFactory::createOne();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        $this->deleteRow($connection, $this->company->getId());
        // A SaaS company: has a chosen value and the old field type.
        $this->deleteRow($connection, $other->getId());
        $connection->insert('app_config', [
            'id' => new Ulid(),
            'company_id' => $other->getId(),
            'setting_key' => BillingTemplateResolver::TEMPLATE_SETTING_KEY,
            'setting_value' => 'modern',
            'description' => 'settings.description.design.template',
            'field_type' => self::SAAS_FIELD_TYPE,
            'form_options' => '{"feature_gated":"custom_templates"}',
            'default_value' => 'default',
        ], ['id' => UlidType::NAME, 'company_id' => UlidType::NAME]);

        $this->migrate($connection);
        $this->migrate($connection);

        $created = $this->row($connection, $this->company->getId());
        self::assertSame('default', $created['setting_value']);
        self::assertSame('settings.description.design.template', $created['description']);
        self::assertSame(InvoiceTemplateType::class, $created['field_type']);
        // MySQL and PostgreSQL store JSON normalised (spacing, key order), so compare the decoded value.
        self::assertSame(['feature_gated' => 'custom_templates'], json_decode((string) $created['form_options'], true, 512, JSON_THROW_ON_ERROR));

        $kept = $this->row($connection, $other->getId());
        self::assertSame('modern', $kept['setting_value']);
        self::assertSame(InvoiceTemplateType::class, $kept['field_type']);

        self::assertSame(
            1,
            (int) $connection->fetchOne(
                'SELECT COUNT(*) FROM app_config WHERE company_id = ? AND setting_key = ?',
                [$this->company->getId(), BillingTemplateResolver::TEMPLATE_SETTING_KEY],
                [UlidType::NAME],
            ),
        );
    }

    public function testDryRunWritesNothing(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->deleteRow($connection, $this->company->getId());

        // What --dry-run does: run up() and postUp() but not the collected SQL.
        $migration = new Version30200_14($connection, new NullLogger());
        $migration->up(new Schema());
        $migration->postUp(new Schema());

        self::assertNotSame([], $migration->getSql());
        self::assertFalse($connection->fetchOne(
            'SELECT 1 FROM app_config WHERE company_id = ? AND setting_key = ?',
            [$this->company->getId(), BillingTemplateResolver::TEMPLATE_SETTING_KEY],
            [UlidType::NAME],
        ));
    }

    public function testCannotBeReverted(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        $this->expectException(IrreversibleMigration::class);

        new Version30200_14($connection, new NullLogger())->down(new Schema());
    }

    private function deleteRow(Connection $connection, mixed $companyId): void
    {
        $connection->executeStatement(
            'DELETE FROM app_config WHERE company_id = ? AND setting_key = ?',
            [$companyId, BillingTemplateResolver::TEMPLATE_SETTING_KEY],
            [UlidType::NAME],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Connection $connection, mixed $companyId): array
    {
        $row = $connection->fetchAssociative(
            'SELECT setting_value, description, field_type, form_options FROM app_config WHERE company_id = ? AND setting_key = ?',
            [$companyId, BillingTemplateResolver::TEMPLATE_SETTING_KEY],
            [UlidType::NAME],
        );
        self::assertIsArray($row);

        return $row;
    }

    private function migrate(Connection $connection): void
    {
        $migration = new Version30200_14($connection, new NullLogger());
        $migration->up(new Schema());

        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }
}
