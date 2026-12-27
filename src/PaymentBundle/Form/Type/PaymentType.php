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

namespace SolidInvoice\PaymentBundle\Form\Type;

use Brick\Math\BigNumber;
use Doctrine\Persistence\ManagerRegistry;
use Money\Currency;
use Override;
use SolidInvoice\PaymentBundle\Entity\PaymentMethod;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\UX\StimulusBundle\Helper\StimulusHelper;
use function array_filter;
use function array_values;

/**
 * @see \SolidInvoice\PaymentBundle\Tests\Form\Type\PaymentTypeTest
 * @extends AbstractType<array{payment_method: mixed, amount: string, capture_online: bool, send_receipt: bool, reference: mixed, notes: string}>
 */
class PaymentType extends AbstractType
{
    private const string STIMULUS_CONTROLLER = 'capture_payment';

    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly StimulusHelper $stimulusHelper,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $paymentMethods = $this->registry->getRepository(PaymentMethod::class)
            ->getAvailablePaymentMethods($options['user'] !== null);

        if (! $options['client_credit']) {
            $paymentMethods = array_values(array_filter(
                $paymentMethods,
                static fn (PaymentMethod $paymentMethod): bool => $paymentMethod->getGatewayName() !== 'credit',
            ));
        }

        $attributes = $this->stimulusHelper->createStimulusAttributes();
        $attributes->addTarget(self::STIMULUS_CONTROLLER, 'paymentMethod');

        $builder->add(
            'payment_method',
            EntityType::class,
            [
                'class' => PaymentMethod::class,
                'choices' => $paymentMethods,
                'required' => true,
                'preferred_choices' => $options['preferred_choices'],
                'constraints' => new Assert\NotBlank(),
                'placeholder' => 'payment.form.payment_method.placeholder',
                'choice_attr' => fn (PaymentMethod $paymentMethod) => ['data-offline' => $paymentMethod->isOffline()],
                'attr' => $attributes->toArray(),
            ]
        );

        $builder->add(
            'amount',
            MoneyType::class,
            [
                'currency' => $options['currency'],
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Callback(function (BigNumber $value, ExecutionContextInterface $context): void {
                        if ($value->isZero() || $value->isNegative()) {
                            $context->buildViolation('payment.amount.greater_than_zero')
                                ->setParameter('{{ value }}', (string) $value->toBigDecimal()->toFloat())
                                ->setParameter('{{ compared_value }}', '0')
                                ->addViolation();
                        }
                    }),
                ],
            ]
        );

        if (null !== $options['user']) {
            $attributes = $this->stimulusHelper->createStimulusAttributes();
            $attributes->addTarget(self::STIMULUS_CONTROLLER, 'captureOnline');

            $builder->add('capture_online', CheckboxType::class, ['data' => true, 'row_attr' => $attributes->toArray()]);
            $builder->add('send_receipt', CheckboxType::class, ['required' => false, 'label' => 'payment.receipt.form.send.label']);
            $builder->add('reference', null, ['required' => false]);
            $builder->add('notes', TextareaType::class, ['required' => false]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $attributes = $this->stimulusHelper->createStimulusAttributes();
        $attributes->addController(self::STIMULUS_CONTROLLER);

        $resolver->setRequired(['user', 'preferred_choices']);
        $resolver->setDefault('currency', null);
        $resolver->setDefault('client_credit', true);
        $resolver->setDefault('attr', $attributes->toArray());
        $resolver->setAllowedTypes('currency', ['null', Currency::class]);
        $resolver->setAllowedTypes('client_credit', 'bool');
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'payment';
    }
}
