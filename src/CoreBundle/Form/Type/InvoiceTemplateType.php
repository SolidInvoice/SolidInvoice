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

namespace SolidInvoice\CoreBundle\Form\Type;

use Override;
use SolidInvoice\CoreBundle\Company\CompanySelectorInterface;
use SolidInvoice\CoreBundle\Templates\BillingTemplateRegistry;
use SolidInvoice\CoreBundle\Templates\BillingTemplateResolver;
use SolidWorx\Platform\LicensingBundle\Client\ProductOffer;
use SolidWorx\Platform\LicensingBundle\Entitlements;
use SolidWorx\Platform\LicensingBundle\ProductCatalog;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use function array_find;
use function array_flip;
use function array_merge;

/**
 * Design-template picker for the settings page. Choices come straight from
 * the {@see BillingTemplateRegistry} filesystem scan, so newly shipped
 * templates appear automatically. Rendered as a card gallery with live
 * previews by the `invoice_template_widget` block in the settings form theme.
 *
 * @extends AbstractType<mixed>
 * @see \SolidInvoice\CoreBundle\Tests\Form\Type\InvoiceTemplateTypeTest
 */
final class InvoiceTemplateType extends AbstractType
{
    public function __construct(
        private readonly BillingTemplateRegistry $registry,
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly CompanySelectorInterface $companySelector,
        // Self-hosted only: the licensing bundle (and so these two) is absent in SaaS mode, which has no locks.
        private readonly ?Entitlements $entitlements = null,
        private readonly ?ProductCatalog $catalog = null,
    ) {
    }

    /**
     * Templates the current company has not unlocked are shown but cannot be picked: the radio is disabled.
     *
     * @param array<string, mixed> $options
     */
    #[Override]
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['locked'] = [];

        $company = $this->companySelector->getCompany()?->toString();

        if (! $this->entitlements instanceof Entitlements || null === $company) {
            return;
        }

        // One price-list lookup per view: a failure is not cached, and each attempt can take the full timeout.
        $offers = null;
        $offersFetched = false;

        foreach ($view->children as $child) {
            $slug = (string) $child->vars['value'];

            if (BillingTemplateRegistry::DEFAULT_SLUG === $slug || $this->entitlements->hasFor(BillingTemplateResolver::entitlement($slug), $company)) {
                continue;
            }

            if (! $offersFetched) {
                $offers = $this->catalog?->offers();
                $offersFetched = true;
            }

            $entitlement = BillingTemplateResolver::entitlement($slug);
            $child->vars['disabled'] = true;
            $view->vars['locked'][$slug] = [
                'unlock_url' => $this->urlGenerator->generate('_template_unlock', ['slug' => $slug]),
                'offer' => array_find($offers ?? [], static fn (ProductOffer $offer): bool => $offer->entitlement === $entitlement),
            ];
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'choices' => array_merge(
                [$this->translator->trans('settings.page.design.template.default') => BillingTemplateRegistry::DEFAULT_SLUG],
                array_flip($this->registry->getChoices()),
            ),
            'expanded' => true,
            'multiple' => false,
            // The settings form marks every field as not required, which would
            // make the expanded choice grow an empty placeholder radio — and
            // the picker widget can't build a preview URL for an empty slug.
            // There is no "no selection" state: the default template is a
            // regular choice.
            'placeholder' => false,
            'empty_data' => BillingTemplateRegistry::DEFAULT_SLUG,
            'translation_domain' => false,
            'choice_translation_domain' => false,
        ]);
    }

    #[Override]
    public function getParent(): string
    {
        return ChoiceType::class;
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'invoice_template';
    }
}
