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

namespace SolidInvoice\SaasBundle\Doctrine\Listener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Entity\CompanyUser;
use SolidInvoice\SaasBundle\Feature\Feature;
use SolidWorx\Platform\PlatformBundle\Exception\SeatLimitReachedException;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;

/**
 * The platform checks seats when it invites, not when the invitation is accepted. An invitation sent
 * before a downgrade would take the company over its new plan, so every new membership is checked too.
 */
#[AsDoctrineListener(Events::prePersist)]
final readonly class SeatLimitListener
{
    public function __construct(
        private UserTenantRepository $memberships,
        private FeatureGate $featureGate,
    ) {
    }

    /**
     * @throws SeatLimitReachedException
     */
    public function prePersist(PrePersistEventArgs $event): void
    {
        $membership = $event->getObject();

        if (! $membership instanceof CompanyUser) {
            return;
        }

        $company = $membership->getTenant();

        if (! $company instanceof Company) {
            return;
        }

        $members = $this->memberships->countActive($company);

        // The first member creates the company, which has no subscription yet.
        if ($members === 0) {
            return;
        }

        if (! $this->featureGate->canUse(Feature::TeamSeats->value, $members, $company)) {
            throw new SeatLimitReachedException();
        }
    }
}
