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

namespace SolidInvoice\CoreBundle\Config;

use SolidInvoice\CoreBundle\Form\Type\CompanyNameSettingType;
use SolidInvoice\CoreBundle\Form\Type\ImageUploadType;
use SolidInvoice\CoreBundle\Form\Type\InvoiceTemplateType;
use SolidInvoice\CoreBundle\Templates\BillingTemplateRegistry;
use SolidInvoice\CoreBundle\Templates\BillingTemplateResolver;
use SolidInvoice\MoneyBundle\Form\Type\CurrencyType;
use SolidInvoice\SettingsBundle\Config\ProviderInterface;
use SolidInvoice\SettingsBundle\DTO\Config;
use SolidInvoice\SettingsBundle\Form\Type\AddressType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;

/**
 * @see \SolidInvoice\CoreBundle\Tests\Config\SystemConfigProviderTest
 */
final class SystemConfigProvider implements ProviderInterface
{
    /**
     * @return Config[]
     */
    public function provide(array $data): array
    {
        return [
            new Config('system/company/logo', null, null, ImageUploadType::class),
            new Config('system/company/company_name', $data['company_name'] ?? null, null, CompanyNameSettingType::class),
            new Config('system/company/contact_details/address', null, null, AddressType::class),
            new Config('system/company/contact_details/email', null, null, EmailType::class),
            new Config('system/company/contact_details/phone_number', null, null, TextType::class),
            new Config('system/company/currency', $data['currency'] ?? null, null, CurrencyType::class),
            new Config(
                BillingTemplateResolver::TEMPLATE_SETTING_KEY,
                BillingTemplateRegistry::DEFAULT_SLUG,
                'settings.description.design.template',
                InvoiceTemplateType::class,
                ['feature_gated' => 'custom_templates'],
            ),
        ];
    }
}
