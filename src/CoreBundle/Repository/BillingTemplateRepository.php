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

namespace SolidInvoice\CoreBundle\Repository;

use Doctrine\Persistence\ManagerRegistry;
use SolidInvoice\CoreBundle\Entity\BillingTemplate;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Templates\BillingDocumentType;
use SolidInvoice\CoreBundle\Templates\BillingTemplateChannel;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;

/**
 * @extends EntityRepository<BillingTemplate>
 */
class BillingTemplateRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BillingTemplate::class);
    }

    public function findActive(Company $company, BillingDocumentType $type, BillingTemplateChannel $channel): ?BillingTemplate
    {
        return $this->findOneBy(['tenant' => $company, 'documentType' => $type, 'channel' => $channel, 'active' => true]);
    }

    public function activate(BillingTemplate $template): void
    {
        $this->getEntityManager()->wrapInTransaction(function () use ($template): void {
            $current = $this->findActive($template->getCompany(), $template->getDocumentType(), $template->getChannel());
            if ($current === $template) {
                return;
            }

            if ($current instanceof BillingTemplate) {
                $current->setActive(false);
                $this->getEntityManager()->flush();
            }

            $template->setActive(true);
        });
    }
}
