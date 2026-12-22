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

use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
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
        $this->getEntityManager()->wrapInTransaction(function (EntityManagerInterface $em) use ($template): void {
            $company = $template->getCompany();
            $connection = $em->getConnection();
            if ($connection->getDatabasePlatform() instanceof SQLitePlatform) {
                // SQLite ignores row locks. Reserve the writer before reading, without changing any rows.
                $connection->executeStatement('UPDATE ' . Company::TABLE_NAME . ' SET id = id WHERE 1 = 0');
            } else {
                // The first activation has no active template to lock.
                $em->lock($company, LockMode::PESSIMISTIC_WRITE);
            }

            $current = $this->findActive($company, $template->getDocumentType(), $template->getChannel());
            if ($current === $template) {
                return;
            }

            if ($current instanceof BillingTemplate) {
                $current->setActive(false);
                $em->flush();
            }

            $template->setActive(true);
        });
    }
}
