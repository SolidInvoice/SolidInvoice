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

namespace SolidInvoice\SaasBundle\Feature;

use Override;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureValue;
use SolidWorx\Platform\PlatformBundle\Feature\SubscribableInterface;
use SolidWorx\Platform\PlatformBundle\Feature\UpgradeOptions;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberSeats;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/**
 * The platform asks for seats under its own `members` key; the plans sell them as `team_seats`.
 */
#[AsDecorator(FeatureGate::class)]
final readonly class MemberSeatsFeatureGate implements FeatureGate
{
    public function __construct(
        #[AutowireDecorated]
        private FeatureGate $inner,
    ) {
    }

    #[Override]
    public function resolve(string $featureKey, ?SubscribableInterface $for = null): FeatureValue
    {
        return $this->inner->resolve($this->planKey($featureKey), $for);
    }

    #[Override]
    public function isEnabled(string $featureKey, ?SubscribableInterface $for = null): bool
    {
        return $this->inner->isEnabled($this->planKey($featureKey), $for);
    }

    #[Override]
    public function canUse(string $featureKey, int $currentUsage = 0, ?SubscribableInterface $for = null): bool
    {
        return $this->inner->canUse($this->planKey($featureKey), $currentUsage, $for);
    }

    #[Override]
    public function remaining(string $featureKey, int $currentUsage = 0, ?SubscribableInterface $for = null): ?int
    {
        return $this->inner->remaining($this->planKey($featureKey), $currentUsage, $for);
    }

    #[Override]
    public function upgradeOptions(string $featureKey): UpgradeOptions
    {
        return $this->inner->upgradeOptions($this->planKey($featureKey));
    }

    private function planKey(string $featureKey): string
    {
        return $featureKey === MemberSeats::FEATURE_KEY ? Feature::TeamSeats->value : $featureKey;
    }
}
