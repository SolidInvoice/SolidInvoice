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

namespace SolidInvoice\CoreBundle\Tests\Functional\Licensing;

use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use SolidInvoice\CoreBundle\Feature\UnlicensedBrandingFeatureGate;
use SolidInvoice\Test\SaasKernel;
use SolidWorx\Platform\LicensingBundle\Feature\LicensedFeatureGate;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Removing branding takes a signed token: editing the licensing products in platform.yaml (or pointing
 * PLATFORM_CONFIG_FILE elsewhere) must not fall through to NoopFeatureGate, which enables everything.
 * The license-carrying case (valid token, normal mapping) is AddonsFlowTest::testBuyReturnClaimActivatesBranding.
 */
#[Group('functional')]
final class BrandingNeedsLicenseTest extends KernelTestCase
{
    public function testBrandingIsOffBelowTheLicensedGate(): void
    {
        $gate = self::getContainer()->get('test.' . FeatureGate::class);
        self::assertInstanceOf(LicensedFeatureGate::class, $gate);

        // What answers when LicensedFeatureGate has no product for the feature.
        $inner = new ReflectionProperty(LicensedFeatureGate::class, 'inner')->getValue($gate);
        self::assertInstanceOf(UnlicensedBrandingFeatureGate::class, $inner);

        self::assertFalse($inner->isEnabled('custom_branding'));
        self::assertFalse($inner->canUse('custom_branding'));
        self::assertNull($inner->remaining('custom_branding'));
        self::assertTrue($inner->upgradeOptions('custom_branding')->isEmpty());
        $value = $inner->resolve('custom_branding');
        self::assertSame(FeatureType::BOOLEAN, $value->type);
        self::assertFalse($value->value);

        // Everything else is still the decorated gate's call.
        self::assertTrue($inner->isEnabled('client_limit'));
    }

    public function testNotRegisteredInSaasMode(): void
    {
        $kernel = new SaasKernel('test', false);
        $kernel->boot();

        try {
            self::assertFalse($kernel->getContainer()->get('test.service_container')->has(UnlicensedBrandingFeatureGate::class));
        } finally {
            $kernel->shutdown();
        }
    }
}
