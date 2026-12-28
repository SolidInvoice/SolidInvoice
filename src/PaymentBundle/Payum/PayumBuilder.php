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

namespace SolidInvoice\PaymentBundle\Payum;

use Override;
use Payum\Core\GatewayFactoryInterface;
use Payum\Core\GatewayInterface;
use Payum\Core\PayumBuilder as BasePayumBuilder;
use Payum\Core\Registry\FallbackRegistry;
use Payum\Core\Registry\RegistryInterface;
use Payum\Core\Registry\SimpleRegistry;
use Payum\Core\Storage\StorageInterface;
use SolidInvoice\PaymentBundle\Payum\Registry\FreshGatewayRegistry;

/**
 * Builds the registry as Payum does, with a FreshGatewayRegistry for the gateways of the companies.
 */
final class PayumBuilder extends BasePayumBuilder
{
    /**
     * @param array<string, GatewayInterface> $gateways
     * @param array<class-string, StorageInterface> $storages
     * @param array<string, GatewayFactoryInterface> $gatewayFactories
     */
    #[Override]
    protected function buildRegistry(array $gateways = [], array $storages = [], array $gatewayFactories = []): RegistryInterface
    {
        $registry = new SimpleRegistry($gateways, $storages, $gatewayFactories);
        $registry->setAddStorageExtensions(false);

        $companyRegistry = new FreshGatewayRegistry($this->gatewayConfigStorage, $registry);
        $companyRegistry->setBackwardCompatibility(false);

        return new FallbackRegistry($this->mainRegistry, new FallbackRegistry($companyRegistry, $registry));
    }
}
