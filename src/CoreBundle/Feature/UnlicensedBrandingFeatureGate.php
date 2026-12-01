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

namespace SolidInvoice\CoreBundle\Feature;

use Override;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureType;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureValue;
use SolidWorx\Platform\PlatformBundle\Feature\SubscribableInterface;
use SolidWorx\Platform\PlatformBundle\Feature\UpgradeOptions;

/**
 * Self-hosted only: registered from config/packages/selfhosted/licensing.php, inside LicensedFeatureGate.
 *
 * LicensedFeatureGate answers `custom_branding` only while platform.yaml maps a product to it. Without
 * that mapping (stanza removed, or PLATFORM_CONFIG_FILE pointed at another file) the feature would fall
 * through to NoopFeatureGate, which enables everything. This gate makes that fall-through answer "no".
 */
final readonly class UnlicensedBrandingFeatureGate implements FeatureGate
{
    private const string FEATURE = 'custom_branding';

    public function __construct(
        private FeatureGate $inner,
    ) {
    }

    #[Override]
    public function resolve(string $featureKey, ?SubscribableInterface $for = null): FeatureValue
    {
        return $featureKey === self::FEATURE
            ? new FeatureValue($featureKey, FeatureType::BOOLEAN, false)
            : $this->inner->resolve($featureKey, $for);
    }

    #[Override]
    public function isEnabled(string $featureKey, ?SubscribableInterface $for = null): bool
    {
        return $featureKey !== self::FEATURE && $this->inner->isEnabled($featureKey, $for);
    }

    #[Override]
    public function canUse(string $featureKey, int $currentUsage = 0, ?SubscribableInterface $for = null): bool
    {
        return $featureKey !== self::FEATURE && $this->inner->canUse($featureKey, $currentUsage, $for);
    }

    #[Override]
    public function remaining(string $featureKey, int $currentUsage = 0, ?SubscribableInterface $for = null): ?int
    {
        return $featureKey === self::FEATURE ? null : $this->inner->remaining($featureKey, $currentUsage, $for);
    }

    #[Override]
    public function upgradeOptions(string $featureKey): UpgradeOptions
    {
        return $featureKey === self::FEATURE ? new UpgradeOptions([]) : $this->inner->upgradeOptions($featureKey);
    }
}
