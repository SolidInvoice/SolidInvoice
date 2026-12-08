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

use Doctrine\Persistence\ManagerRegistry;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Service\ResetInterface;

/**
 * SolidInvoice's name for the platform's tenant scope. The company in scope is the platform's
 * current tenant, so the platform's filter, persist listener and write guard all follow it.
 */
final class CompanySelector implements CompanySelectorInterface, ResetInterface
{
    /**
     * @var array{host: string, scheme: string, httpPort: int, httpsPort: int}|null
     */
    private ?array $originalRequestContext = null;

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly TenantManager $tenantManager,
        private readonly ManagerRegistry $registry,
        private readonly ?RequestContext $requestContext = null,
    ) {
    }

    public function getCompany(): ?Ulid
    {
        return $this->tenantContext->getTenantId();
    }

    public function switchCompany(Ulid $companyId): void
    {
        $this->tenantManager->switchTo($companyId);

        $this->applyCustomDomain($companyId);
    }

    public function reset(): void
    {
        $this->tenantContext->clear();

        $this->restoreRequestContext();
    }

    private function applyCustomDomain(Ulid $companyId): void
    {
        if (! $this->requestContext instanceof RequestContext) {
            return;
        }

        $company = $this->registry->getRepository(Company::class)->find($companyId);
        $customDomain = $company?->getCustomDomain();

        if ($customDomain === null || $customDomain === '') {
            return;
        }

        $this->originalRequestContext ??= [
            'host' => $this->requestContext->getHost(),
            'scheme' => $this->requestContext->getScheme(),
            'httpPort' => $this->requestContext->getHttpPort(),
            'httpsPort' => $this->requestContext->getHttpsPort(),
        ];

        $this->requestContext->setHost($customDomain);
        $this->requestContext->setScheme('https');
        $this->requestContext->setHttpsPort(443);
    }

    private function restoreRequestContext(): void
    {
        if (! $this->requestContext instanceof RequestContext || $this->originalRequestContext === null) {
            return;
        }

        $this->requestContext->setHost($this->originalRequestContext['host']);
        $this->requestContext->setScheme($this->originalRequestContext['scheme']);
        $this->requestContext->setHttpPort($this->originalRequestContext['httpPort']);
        $this->requestContext->setHttpsPort($this->originalRequestContext['httpsPort']);

        $this->originalRequestContext = null;
    }
}
