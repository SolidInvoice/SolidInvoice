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

namespace SolidInvoice\CoreBundle\Licensing;

use SolidInvoice\CoreBundle\Company\CompanySelectorInterface;
use SolidWorx\Platform\LicensingBundle\SubjectResolver;

/**
 * Subject-scoped products (design templates) are bound to the selected company.
 * @see \SolidInvoice\CoreBundle\Tests\Licensing\CompanySubjectResolverTest
 */
final readonly class CompanySubjectResolver implements SubjectResolver
{
    public function __construct(
        private CompanySelectorInterface $companySelector,
    ) {
    }

    public function current(): ?string
    {
        return $this->companySelector->getCompany()?->toString();
    }
}
