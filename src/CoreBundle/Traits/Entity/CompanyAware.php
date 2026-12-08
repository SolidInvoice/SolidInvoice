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

namespace SolidInvoice\CoreBundle\Traits\Entity;

use LogicException;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareTrait;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Uid\Ulid;
use function sprintf;

/**
 * The platform's tenant relation, named for SolidInvoice: the tenant is a {@see Company}.
 *
 * `platform.multi_tenancy.tenant_column` maps the relation to the `company_id` column. The platform
 * fills it on persist from the company in scope, and its filter scopes every query to that
 * company. A class using this trait must implement
 * {@see \SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface}.
 */
trait CompanyAware
{
    use TenantAwareTrait;

    #[Ignore]
    public function getCompany(): Company
    {
        if (! $this->tenant instanceof Company) {
            throw new LogicException(sprintf('%s has no company yet: it is set when the entity is persisted.', static::class));
        }

        return $this->tenant;
    }

    public function setCompany(Company $company): self
    {
        $this->tenant = $company;

        return $this;
    }

    #[Groups(['searchable'])]
    public function getCompanyId(): ?string
    {
        return $this->getTenantId()?->toBase58();
    }

    #[Ignore]
    public function getTenant(): ?TenantInterface
    {
        return $this->tenant;
    }

    #[Ignore]
    public function getTenantId(): ?Ulid
    {
        return $this->tenant?->getId();
    }
}
