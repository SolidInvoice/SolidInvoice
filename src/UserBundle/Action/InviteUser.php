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

use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Members\CurrentTenant;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberSeats;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page with the invite form. The form posts to the platform, which checks the seats again.
 */
final class InviteUser extends AbstractController
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly MemberSeats $seats,
    ) {
    }

    public function __invoke(): Response
    {
        return $this->render($this->seats->hasFree($this->currentTenant->get())
            ? '@SolidInvoiceUser/Users/invite.html.twig'
            : '@SolidInvoiceUser/Users/invite_gated.html.twig');
    }
}
