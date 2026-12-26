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

namespace SolidInvoice\UserBundle\Action;

use SolidInvoice\UserBundle\Repository\UserRepository;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Members\CurrentTenant;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use Symfony\Bridge\Twig\Attribute\Template;

final readonly class Users
{
    public function __construct(
        private UserRepository $userRepository,
        private UserTenantRepository $memberships,
        private InvitationRepository $invitations,
        private CurrentTenant $currentTenant,
    ) {
    }

    /**
     * @return array{totalActiveUsers: int, totalPendingInvitations: int, recentlyJoinedCount: int, seatsUsage: int, invitations: array<Invitation>}
     */
    #[Template('@SolidInvoiceUser/Users/index.html.twig')]
    public function __invoke(): array
    {
        $company = $this->currentTenant->get();
        $pending = $this->invitations->countPending($company);

        return [
            'totalActiveUsers' => $this->userRepository->getUserCount(),
            'totalPendingInvitations' => $pending,
            'recentlyJoinedCount' => $this->userRepository->getRecentlyJoinedCount(30),
            'seatsUsage' => $this->memberships->countActive($company) + $pending,
            // Expired ones too, so they can be sent again.
            'invitations' => $this->invitations->findBy(
                ['tenant' => $company, 'acceptedAt' => null, 'revokedAt' => null],
                ['createdAt' => 'DESC'],
            ),
        ];
    }
}
