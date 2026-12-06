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

namespace SolidInvoice\CoreBundle\Tests\Config;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidInvoice\CoreBundle\Config\SystemConfigProvider;
use SolidInvoice\CoreBundle\Form\Type\InvoiceTemplateType;
use SolidInvoice\CoreBundle\Templates\BillingTemplateRegistry;
use SolidInvoice\CoreBundle\Templates\BillingTemplateResolver;

#[CoversClass(SystemConfigProvider::class)]
final class SystemConfigProviderTest extends TestCase
{
    public function testDesignTemplateIsRegisteredAndGatedByCustomTemplates(): void
    {
        $matches = array_values(array_filter(
            new SystemConfigProvider()->provide([]),
            static fn ($config): bool => BillingTemplateResolver::TEMPLATE_SETTING_KEY === $config->key,
        ));

        self::assertCount(1, $matches);
        self::assertSame(BillingTemplateRegistry::DEFAULT_SLUG, $matches[0]->value);
        self::assertSame(InvoiceTemplateType::class, $matches[0]->formType);
        // Trial users can try custom templates, so no trial_restricted here.
        self::assertSame(['feature_gated' => 'custom_templates'], $matches[0]->formOptions);
    }
}
