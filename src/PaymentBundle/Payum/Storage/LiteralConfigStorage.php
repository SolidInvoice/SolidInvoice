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

namespace SolidInvoice\PaymentBundle\Payum\Storage;

use Override;
use Payum\Core\Model\GatewayConfig;
use Payum\Core\Model\GatewayConfigInterface;
use Payum\Core\Storage\IdentityInterface;
use Payum\Core\Storage\StorageInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use function array_map;
use function is_string;

/**
 * Hands the saved gateway settings to Payum as literal text.
 *
 * When Payum builds a gateway it resolves "%parameter%", "@service" and "Class::method" strings in the config.
 * That is meant for config written in code, but the settings here are typed by users. Payum replaces a closure
 * with what it returns and does not look at the result again, so each string is wrapped in one.
 *
 * The negative priority puts this around Payum's own decorator, which decrypts the settings.
 *
 * @see \SolidInvoice\PaymentBundle\Tests\Payum\Storage\LiteralConfigStorageTest
 */
#[AsDecorator('payum.dynamic_gateways.config_storage', priority: -10)]
final readonly class LiteralConfigStorage implements StorageInterface
{
    public function __construct(
        #[AutowireDecorated]
        private StorageInterface $storage,
    ) {
    }

    /**
     * Payum only reads gateways through this method.
     *
     * @param array<string, mixed> $criteria
     *
     * @return list<GatewayConfigInterface>
     */
    #[Override]
    public function findBy(array $criteria): array
    {
        $literal = [];

        foreach ($this->storage->findBy($criteria) as $saved) {
            if ($saved instanceof GatewayConfigInterface) {
                $literal[] = $this->literal($saved);
            }
        }

        return $literal;
    }

    #[Override]
    public function create(): object
    {
        return $this->storage->create();
    }

    #[Override]
    public function support($model): bool
    {
        return $this->storage->support($model);
    }

    #[Override]
    public function update($model): void
    {
        $this->storage->update($model);
    }

    #[Override]
    public function delete($model): void
    {
        $this->storage->delete($model);
    }

    #[Override]
    public function find($id): ?object
    {
        return $this->storage->find($id);
    }

    #[Override]
    public function identify($model): IdentityInterface
    {
        return $this->storage->identify($model);
    }

    private function literal(GatewayConfigInterface $saved): GatewayConfigInterface
    {
        $config = new GatewayConfig();
        $config->setGatewayName($saved->getGatewayName());
        $config->setFactoryName($saved->getFactoryName());
        $config->setConfig(array_map(
            static fn (mixed $value): mixed => is_string($value) ? static fn (): string => $value : $value,
            $saved->getConfig() ?? [],
        ));

        return $config;
    }
}
