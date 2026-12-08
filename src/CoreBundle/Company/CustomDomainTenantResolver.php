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

namespace SolidInvoice\CoreBundle\Company;

use Override;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Listener\HostRoutingListener;
use SolidWorx\Platform\PlatformBundle\Tenant\Resolver\LockingTenantResolverInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Ulid;

/**
 * A request on a company's custom domain is that company's, and cannot switch to another.
 *
 * Replaces the platform's domain resolver, which would honour a domain whose company's plan no
 * longer includes `custom_domain`. {@see HostRoutingListener} has already resolved the host
 * against that gate, earlier in the request. A signed-in user who is not a member of the company
 * is refused by the platform's access check (403).
 *
 * @see \SolidInvoice\CoreBundle\Tests\Company\CustomDomainTenantResolverTest
 */
#[AutoconfigureTag(name: 'platform.tenant_resolver', attributes: ['priority' => 30])]
final readonly class CustomDomainTenantResolver implements LockingTenantResolverInterface
{
    #[Override]
    public function resolve(Request $request): ?Ulid
    {
        $resolved = $request->attributes->get(HostRoutingListener::REQUEST_ATTR);

        if (! $resolved instanceof ResolvedHost || ! $resolved->isCustomDomain() || ! $resolved->company instanceof Company) {
            return null;
        }

        return $resolved->company->getId();
    }
}
