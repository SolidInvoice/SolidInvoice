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

namespace SolidInvoice\CoreBundle\Twig\Extension;

use DateInterval;
use Money\Currencies\ISOCurrencies;
use Money\Formatter\IntlMoneyFormatter;
use Money\Money;
use NumberFormatter;
use SolidInvoice\SaasBundle\Plan\DefaultPlanProvider;
use SolidInvoice\SaasBundle\Plan\TrialPeriod;
use SolidInvoice\UserBundle\Entity\User;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Trial\TrialManagerInterface;
use SolidWorx\Toggler\ToggleInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

/**
 * What creating another company will cost the signed-in user, for the company creation page.
 */
final readonly class CompanyPlanOfferExtension
{
    public function __construct(
        private Security $security,
        private ToggleInterface $toggler,
        private ?TrialManagerInterface $trialManager = null,
        private ?DefaultPlanProvider $defaultPlanProvider = null,
    ) {
    }

    /**
     * @return array{planPrice: ?string, userHasTrial: bool, planHasTrial: bool, trialDuration: ?DateInterval, planIsFree: bool}
     */
    #[AsTwigFunction(name: 'company_plan_offer')]
    public function offer(): array
    {
        $offer = [
            'planPrice' => null,
            'userHasTrial' => false,
            'planHasTrial' => false,
            'trialDuration' => null,
            'planIsFree' => false,
        ];

        $user = $this->security->getUser();

        if (! $user instanceof User || ! $this->toggler->isActive('saas_enabled')) {
            return $offer;
        }

        $offer['userHasTrial'] = $this->trialManager?->userHasTrial($user) ?? false;
        $plan = $this->defaultPlanProvider?->get();

        // A Free default is activated for every new company, so it holds
        // whether or not the user has had a trial before.
        $offer['planIsFree'] = $plan instanceof Plan && $plan->isFree() && ! new TrialPeriod()->hasTrial($plan);

        // Only surface the default plan's price/trial when this is the
        // user's first company — additional companies route through the
        // plan picker after creation, so the price isn't known yet.
        if (! $offer['userHasTrial'] && ! $offer['planIsFree'] && $plan instanceof Plan) {
            $formatter = new IntlMoneyFormatter(
                new NumberFormatter('en_US', NumberFormatter::CURRENCY),
                new ISOCurrencies()
            );
            $offer['planPrice'] = $formatter->format(Money::USD($plan->getPrice()));
            $offer['trialDuration'] = $plan->getTrialDuration();
            $offer['planHasTrial'] = new TrialPeriod()->hasTrial($plan);
        }

        return $offer;
    }
}
