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

namespace SolidInvoice\SaasBundle\EventSubscriber;

use Psr\Clock\ClockInterface;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Repository\CompanyRepository;
use SolidInvoice\SaasBundle\Action\ChoosePlanAction;
use SolidInvoice\SaasBundle\Message\SendTrialDowngradedEmailMessage;
use SolidInvoice\SaasBundle\Service\BillingMode;
use SolidInvoice\SaasBundle\Service\TrialBanner;
use SolidInvoice\SaasBundle\Service\TrialBannerResolver;
use SolidWorx\Platform\PlatformBundle\Controller\Security\ResendVerificationEmail;
use SolidWorx\Platform\PlatformBundle\Controller\Security\VerifyEmail;
use SolidWorx\Platform\PlatformBundle\Tenant\Scope\TenantScopeGuardListener;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Exception\NoFreePlanConfiguredException;
use SolidWorx\Platform\SaasBundle\Repository\PlanRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionManager;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionProviderInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use function in_array;

/**
 * @see \SolidInvoice\SaasBundle\Tests\EventSubscriber\RequestListenerTest
 */
final readonly class RequestListener
{
    private const array SKIPPED_ROUTES = [
        // Always leave a way out of a blocking page. This matters most in
        // paid-trial mode, where every new signup sits at PENDING until they
        // complete checkout — without this they could not even sign out.
        '_logout',

        // The verification banner is shown on the blocking pages too, so its button and the
        // link in the email have to work from behind them.
        VerifyEmail::ROUTE_NAME,
        ResendVerificationEmail::ROUTE_NAME,

        // Switching to another company is the way out of this one's blocking page.
        TenantScopeGuardListener::SELECT_ROUTE,
        '_view_quote_external',
        '_view_invoice_external',
        'billing_index',
        'saas_subscription_checkout',
        'saas_subscription_welcome',
        'saas_subscription_plans',
        'saas_subscription_choose',
        'saas_subscription_change',
        'saas_subscription_change_confirm',
        'saas_subscription_cancel_downgrade',
        'saas_payment_success',

        // Debug routes
        '_wdt',
        '_wdt_stylesheet',
        '_profiler',
        '_profiler_search',
        '_profiler_search_bar',
        '_profiler_search_results',
        '_profiler_router',
    ];

    public function __construct(
        private CompanySelector $companySelector,
        private CompanyRepository $companyRepository,
        private SubscriptionProviderInterface $subscriptionManager,
        private PlanRepositoryInterface $planRepository,
        private Environment $twig,
        private Security $security,
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
        private TrialBannerResolver $trialBannerResolver,
        private TranslatorInterface $translator,
        private BillingMode $billingMode,
        private SubscriptionManager $subscriptions,
        private MessageBusInterface $bus,
    ) {
    }

    #[AsEventListener(event: RequestEvent::class)]
    public function onRequest(RequestEvent $event): void
    {
        $subscription = $this->getSubscription($event->getRequest());

        if (! $subscription instanceof Subscription) {
            return;
        }

        switch ($subscription->getStatus()) {
            case SubscriptionStatus::PENDING:
                if ($this->billingMode->requiresCardForTrial()) {
                    // Card-required onboarding funnels to one welcoming
                    // activation page instead of the plan picker. Redirecting
                    // (rather than rendering inline) keeps that page on a single
                    // canonical URL, and because the redirect stands for as long
                    // as the subscription is PENDING, a user who logs out and
                    // comes back weeks later lands straight back on it.
                    $event->setResponse(
                        new RedirectResponse($this->urlGenerator->generate('saas_subscription_welcome'))
                    );

                    break;
                }

                $event->setResponse(
                    new Response(
                        $this->twig->render('@SolidInvoiceSaas/subscription/pending.html.twig', [
                            'subscription' => $subscription,
                            'plans' => $this->planRepository->findAllOrdered(),
                        ]),
                    )
                );
                break;
            case SubscriptionStatus::PAUSED:
                $event->setResponse(
                    new Response(
                        $this->twig->render('@SolidInvoiceSaas/subscription/paused.html.twig', [
                            'subscription' => $subscription,
                        ]),
                    )
                );
                break;
            case SubscriptionStatus::CANCELLED:
            case SubscriptionStatus::EXPIRED:
                if ($subscription->getEndDate() > $this->clock->now()) {
                    return;
                }

                $event->setResponse(
                    new Response(
                        $this->twig->render('@SolidInvoiceSaas/subscription/cancelled.html.twig', [
                            'subscription' => $subscription,
                        ]),
                    )
                );
                break;
            case SubscriptionStatus::TRIAL:
                if ($subscription->getEndDate() > $this->clock->now()) {
                    break;
                }

                // A local (no-card) trial ends on the Free plan. The hourly
                // DowngradeExpiredTrialsCommand does the same; this covers the
                // gap before it runs. A Lemon Squeezy trial is left to the
                // provider's webhooks, and the wall stays as the fallback.
                if (! $subscription->isExternallyBilled() && $this->downgradeToFree($event->getRequest(), $subscription)) {
                    break;
                }

                $event->setResponse(
                    new Response(
                        $this->twig->render('@SolidInvoiceSaas/subscription/trial_expired.html.twig', [
                            'subscription' => $subscription,
                            'coupon_code' => $this->billingMode->couponCode(),
                            'coupon_percent' => $this->billingMode->couponPercent(),
                        ]),
                    )
                );

                break;
        }
    }

    #[AsEventListener(event: ResponseEvent::class)]
    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();

        if (! $request->isMethod('GET') || $response->getStatusCode() !== Response::HTTP_OK) {
            return;
        }

        $subscription = $this->getSubscription($request);
        if (! $subscription instanceof Subscription) {
            return;
        }

        $banner = $this->trialBannerResolver->resolve($subscription);
        if (! $banner instanceof TrialBanner) {
            return;
        }

        $content = $response->getContent();
        if ($content === false || $content === '') {
            return;
        }

        $html = $this->twig->render('@SolidInvoiceSaas/_alert_banner.html.twig', [
            'type' => $banner->type,
            'icon' => $banner->icon,
            'title' => $this->translator->trans($banner->titleKey, $banner->params),
            'message' => $this->translator->trans($banner->messageKey, $banner->params),
            'cta_label' => $this->translator->trans($banner->ctaLabelKey, $banner->params),
            'cta_url' => $this->urlGenerator->generate('saas_subscription_checkout', $banner->planId !== null ? [ChoosePlanAction::PENDING_PLAN_QUERY_PARAMETER => $banner->planId] : []),
            'code' => $banner->code,
        ]);

        $content = preg_replace_callback(
            '/<div class="page-wrapper">/',
            static fn (): string => '<div class="page-wrapper">' . $html,
            $content,
            1
        );

        $response->setContent($content);
    }

    private function downgradeToFree(Request $request, Subscription $subscription): bool
    {
        try {
            $this->subscriptions->downgradeToFree($subscription);
        } catch (NoFreePlanConfiguredException) {
            return false;
        }

        $this->bus->dispatch(new SendTrialDowngradedEmailMessage($subscription->getId()));

        $session = $request->hasSession() ? $request->getSession() : null;

        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('info', 'saas.flash.trial_ended_on_free');
        }

        return true;
    }

    private function getSubscription(Request $request): ?Subscription
    {
        if ($request->attributes->get('_stateless') === true) {
            return null;
        }

        if (in_array($request->attributes->get('_route'), self::SKIPPED_ROUTES, true)) {
            return null;
        }

        if (! $this->security->getUser() instanceof UserInterface) {
            return null;
        }

        $companyId = $this->companySelector->getCompany();

        if (! $companyId instanceof Ulid) {
            return null;
        }

        $company = $this->companyRepository->find($companyId);

        if (! $company instanceof Company) {
            return null;
        }

        return $this->subscriptionManager->getSubscriptionFor($company);
    }
}
