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

namespace SolidInvoice\PaymentBundle\Payum\Registry;

use Override;
use Payum\Core\GatewayInterface;
use Payum\Core\Registry\DynamicRegistry;

/**
 * Loads a gateway each time it is asked for. Payum keeps it by name, and in worker mode the next request can be for
 * another company that uses the same name.
 *
 * @see \SolidInvoice\PaymentBundle\Tests\Functional\PaymentGatewayCompanyTest
 */
final class FreshGatewayRegistry extends DynamicRegistry
{
    #[Override]
    public function getGateway($name): GatewayInterface
    {
        // Payum stores the loaded gateway on the object, so it only ends up on a copy.
        $registry = clone $this;

        return $registry->load($name);
    }

    private function load(string $name): GatewayInterface
    {
        return parent::getGateway($name);
    }
}
