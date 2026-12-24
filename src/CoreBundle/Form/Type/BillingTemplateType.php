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

use SolidInvoice\CoreBundle\Templates\BillingTemplateRenderer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @extends AbstractType<array{name: string, content: string}>
 */
final class BillingTemplateType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'label.name',
                'attr' => ['maxlength' => 100],
                'constraints' => [new NotBlank(groups: ['save']), new Length(max: 100)],
            ])
            ->add('content', TextareaType::class, [
                'label' => 'billing_template.source',
                'trim' => false,
                'attr' => [
                    'rows' => 18,
                    'spellcheck' => 'false',
                    'data-controller' => 'code-editor',
                    'data-action' => 'input->billing-template-preview#schedule',
                ],
                'constraints' => [
                    new NotBlank(),
                    new Length(max: BillingTemplateRenderer::MAX_SOURCE_BYTES, countUnit: Length::COUNT_BYTES),
                ],
            ]);
    }
}
