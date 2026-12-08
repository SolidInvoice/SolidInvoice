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

namespace SolidInvoice\CoreBundle\Doctrine\Listener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use JsonException;
use Psr\EventDispatcher\EventDispatcherInterface;
use SolidInvoice\CoreBundle\Company\DefaultData;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Event\CompanyCreatedEvent;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;

/**
 * Seeds a new company once the flush that created it is done. Not in postPersist: that flush
 * has not written the creator's membership yet, and the platform refuses to put a company in
 * scope for a signed-in user who is not a member of it.
 */
#[AsEntityListener(Events::postPersist, entity: Company::class)]
#[AsDoctrineListener(Events::postFlush)]
final class CompanyCreatedListener
{
    /**
     * @var list<Company>
     */
    private array $created = [];

    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly DefaultData $defaultData,
        private readonly TenantManager $tenantManager,
    ) {
    }

    public function postPersist(Company $company): void
    {
        $this->created[] = $company;
    }

    /**
     * @throws JsonException
     */
    public function postFlush(): void
    {
        // Taken first: seeding flushes, which comes back here.
        $created = $this->created;
        $this->created = [];

        foreach ($created as $company) {
            $this->eventDispatcher->dispatch(new CompanyCreatedEvent($company));

            /** @TODO: Need a different way to specify the currency and not add it to the company entity */
            $this->tenantManager->runAs($company, fn () => ($this->defaultData)($company, ['currency' => $company->currency]));
        }
    }
}
