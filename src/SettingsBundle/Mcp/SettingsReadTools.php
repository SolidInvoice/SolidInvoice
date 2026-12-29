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

namespace SolidInvoice\SettingsBundle\Mcp;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Repository\CompanyRepository;
use SolidInvoice\McpBundle\Mcp\Attribute\McpScopeRequired;
use SolidInvoice\McpBundle\Mcp\McpScopeGuard;
use SolidInvoice\McpBundle\Mcp\Output\CompanyInfoOutput;
use SolidInvoice\McpBundle\Mcp\Output\McpOutput;
use SolidInvoice\McpBundle\Security\McpScope;
use SolidInvoice\SettingsBundle\SystemConfig;
use Symfony\Component\Uid\Ulid;

final readonly class SettingsReadTools
{
    public function __construct(
        private CompanyRepository $companyRepository,
        private CompanySelector $companySelector,
        private McpScopeGuard $scopeGuard,
        private SystemConfig $systemConfig,
    ) {
    }

    /**
     * Basic information about the company this token is bound to.
     */
    #[McpTool(name: 'get_company_info', title: 'Get company info', description: 'Return id, name, and default currency for the active company.', annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false))]
    #[McpScopeRequired(McpScope::Read)]
    #[McpOutput(CompanyInfoOutput::class)]
    public function getCompanyInfo(): CompanyInfoOutput
    {
        $this->scopeGuard->require(McpScope::Read);

        $companyId = $this->companySelector->getCompany();

        if (! $companyId instanceof Ulid) {
            throw new ToolCallException('No active company on this request.');
        }

        $company = $this->companyRepository->find($companyId);

        if (! $company instanceof Company) {
            throw new ToolCallException('Active company not found.');
        }

        return new CompanyInfoOutput(
            id: $company->getId()->toBase58(),
            name: $company->getName(),
            currency: $this->systemConfig->get(SystemConfig::CURRENCY_CONFIG_PATH),
        );
    }
}
