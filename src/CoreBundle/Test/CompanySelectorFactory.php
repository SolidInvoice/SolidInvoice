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

namespace SolidInvoice\CoreBundle\Test;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Mockery;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantLock;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Routing\RequestContext;

/**
 * A CompanySelector for unit tests: a real tenant context with no listeners, so switching
 * company only records it. Functional tests take the container's selector instead.
 */
final class CompanySelectorFactory
{
    public static function create(ManagerRegistry $registry, ?RequestContext $requestContext = null): CompanySelector
    {
        $tenantContext = new TenantContext(new EventDispatcher());
        $entityManager = Mockery::mock(EntityManagerInterface::class);

        return new CompanySelector(
            $tenantContext,
            new TenantManager($tenantContext, $entityManager, new TenantLock()),
            $registry,
            $requestContext,
        );
    }
}
