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

namespace SolidInvoice\UserBundle\Form\Extension;

use Override;
use SolidWorx\Platform\PlatformBundle\Form\Type\Tenant\InvitationRegistrationType;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\IsTrue;

/**
 * Invited people accept the same terms as everyone who registers.
 */
final class InvitationTermsExtension extends AbstractTypeExtension
{
    #[Override]
    public static function getExtendedTypes(): iterable
    {
        return [InvitationRegistrationType::class];
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('acceptTerms', CheckboxType::class, [
            'mapped' => false,
            'required' => true,
            'label' => 'security.register.terms_agreement_html',
            'label_html' => true,
            'constraints' => [new IsTrue(message: 'user.register.accept_terms')],
        ]);
    }
}
