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

namespace SolidInvoice\UserBundle\EventSubscriber;

use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Enum\SignupMethod;
use SolidInvoice\UserBundle\Onboarding\Manager\OnboardingManager;
use SolidWorx\Platform\PlatformBundle\Tenant\Event\InvitationAcceptedEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class InvitationAcceptedListener
{
    public function __construct(
        private OnboardingManager $onboardingManager,
    ) {
    }

    public function __invoke(InvitationAcceptedEvent $event): void
    {
        $user = $event->getUser();

        if (! $user instanceof User) {
            return;
        }

        if ($event->isNewUser()) {
            $user->setSignupMethod(SignupMethod::Invitation);
        }

        // Someone who joins an existing company has no company to set up. This also flushes the user.
        if (! $this->onboardingManager->isOnboardingComplete($user)) {
            $this->onboardingManager->dismissOnboarding($user);
        }
    }
}
