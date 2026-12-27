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
use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Payum\Core\Security\CypherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use function json_encode;

/**
 * A service (see config/services.php), so it receives the cypher. A closure, because the cypher needs the app
 * secret, which does not exist yet while SolidInvoice is being installed.
 *
 * @see \SolidInvoice\CoreBundle\Tests\Migration\EncryptGatewayConfigMigrationTest
 */
final class Version30200_26 extends AbstractMigration
{
    /**
     * @param Closure(): CypherInterface $cypher
     */
    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        #[AutowireServiceClosure('payum.dynamic_gateways.cypher')]
        private readonly Closure $cypher,
    ) {
        parent::__construct($connection, $logger);
    }

    public function getDescription(): string
    {
        return 'Encrypt the payment gateway settings that were saved as plain text';
    }

    public function isTransactional(): bool
    {
        return ! $this->platform instanceof AbstractMySQLPlatform && ! $this->platform instanceof OraclePlatform;
    }

    public function up(Schema $schema): void
    {
        $json = Type::getType(Types::JSON);

        foreach ($this->connection->fetchAllAssociative('SELECT id, config FROM payment_methods') as $row) {
            $config = $json->convertToPHPValue($row['config'], $this->platform);

            if (null === $config || [] === $config || ($config['encrypted'] ?? false) === true) {
                continue;
            }

            // The format PaymentMethod::decrypt() reads.
            $payload = ($this->cypher)()->encrypt(json_encode($config, JSON_THROW_ON_ERROR));

            $this->addSql(
                'UPDATE payment_methods SET config = ? WHERE id = ?',
                [['encrypted' => true, 'payload' => $payload], $row['id']],
                [Types::JSON, Types::STRING],
            );
        }
    }

    public function down(Schema $schema): void
    {
        // Nothing to undo: every version that reads this table can also read encrypted settings.
    }
}
