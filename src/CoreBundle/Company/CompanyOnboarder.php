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

namespace SolidInvoice\CoreBundle\Company;

use Override;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Onboarding\Manager\OnboardingManager;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\Onboarding\TenantOnboarder;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantSessionStorage;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Creates a company from the platform's onboarding page, the user's first or another one.
 *
 * The platform persists the company and the membership, puts the company in scope and
 * remembers it for the session. This adds the owner, and finishes a new user's onboarding: their
 * first company opens the invoice editor, so the first thing they do is send a real invoice.
 *
 * @see \SolidInvoice\CoreBundle\Tests\Functional\CreateCompanyTest
 * @see \SolidInvoice\UserBundle\Tests\Functional\OnboardingFlowTest
 */
#[AsDecorator(TenantOnboarder::class)]
final readonly class CompanyOnboarder implements TenantOnboarder
{
    public function __construct(
        #[AutowireDecorated]
        private TenantOnboarder $inner,
        private OnboardingManager $onboardingManager,
        private TenantSessionStorage $sessionStorage,
        private UrlGeneratorInterface $urlGenerator,
        private RequestStack $requestStack,
    ) {
    }

    #[Override]
    public function onboard(TenantInterface $tenant, UserInterface $user): void
    {
        if (! $tenant instanceof Company || ! $user instanceof User) {
            $this->inner->onboard($tenant, $user);

            return;
        }

        $firstCompany = $user->getCompanies()->isEmpty();
        $tenant->setOwner($user);

        $this->inner->onboard($tenant, $user);

        if (! $firstCompany) {
            return;
        }

        $this->onboardingManager->completeOnboarding($user);

        // The editor opens in new-client mode for a company with no clients.
        $this->sessionStorage->setTargetPath($this->urlGenerator->generate('_invoices_create'));

        $session = $this->requestStack->getSession();

        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('info', 'onboarding.flash.first_invoice');
        }
    }
}
