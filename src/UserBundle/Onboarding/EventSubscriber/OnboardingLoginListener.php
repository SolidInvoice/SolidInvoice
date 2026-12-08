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

namespace SolidInvoice\UserBundle\Onboarding\EventSubscriber;

use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Onboarding\Manager\OnboardingManager;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Marks onboarding as done for a user who joined a company without creating one (an invited
 * user), so they are never counted as a signup that did not finish.
 *
 * A user with no company is sent to the platform's onboarding page by its scope guard, which is
 * where onboarding completes ({@see \SolidInvoice\CoreBundle\Company\CompanyOnboarder}).
 */
final readonly class OnboardingLoginListener
{
    public function __construct(
        private OnboardingManager $onboardingManager,
    ) {
    }

    #[AsEventListener(event: LoginSuccessEvent::class, priority: -10)]
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();

        if (! $user instanceof User || $user->getCompanies()->isEmpty()) {
            return;
        }

        if (! $this->onboardingManager->isOnboardingComplete($user)) {
            $this->onboardingManager->dismissOnboarding($user);
        }
    }
}
