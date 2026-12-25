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

namespace SolidInvoice\InvoiceBundle\Form\Type;

use Doctrine\ORM\EntityRepository;
use JsonException;
use Money\Currency;
use Override;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use SolidInvoice\ClientBundle\Entity\Client;
use SolidInvoice\ClientBundle\Entity\Contact;
use SolidInvoice\ClientBundle\Form\ClientAutocompleteType;
use SolidInvoice\CoreBundle\Enum\CustomFieldTarget;
use SolidInvoice\CoreBundle\Form\Type\CustomFieldValueCollectionType;
use SolidInvoice\CoreBundle\Form\Type\DiscountType;
use SolidInvoice\CoreBundle\Generator\BillingIdGenerator;
use SolidInvoice\InvoiceBundle\DTO\InvoiceFormDTO;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\InvoiceBundle\Enum\InvoiceClientMode;
use SolidInvoice\InvoiceBundle\Enum\PaymentTerms;
use SolidInvoice\MoneyBundle\Form\Type\HiddenMoneyType;
use SolidInvoice\ProductBundle\Form\Type\ProductAutocompleteType;
use SolidInvoice\SaasBundle\Feature\Feature;
use SolidInvoice\SettingsBundle\SystemConfig;
use SolidInvoice\TaxBundle\Form\Type\InvoiceTaxType;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SortDirection;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\UX\LiveComponent\Form\Type\LiveCollectionType;
use Symfonycasts\DynamicForms\DependentField;
use Symfonycasts\DynamicForms\DynamicFormBuilder;

/**
 * @see \SolidInvoice\InvoiceBundle\Tests\Form\Type\InvoiceTypeTest
 * @extends AbstractType<InvoiceFormDTO>
 */
class InvoiceType extends AbstractType
{
    public function __construct(
        private readonly SystemConfig $systemConfig,
        private readonly BillingIdGenerator $billingIdGenerator,
        private readonly FeatureGate $featureGate,
    ) {
    }

    /**
     * @throws ContainerExceptionInterface|NotFoundExceptionInterface|JsonException
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder = new DynamicFormBuilder($builder);

        $builder->add(
            'clientMode',
            EnumType::class,
            [
                'class' => InvoiceClientMode::class,
                'expanded' => true,
                'label' => false,
                'choice_attr' => fn () => ['data-action' => 'live#$render'],
            ]
        );

        // Existing client selection (mode='existing')
        $builder->addDependent('client', 'clientMode', function (DependentField $field, ?InvoiceClientMode $mode): void {
            if ($mode === InvoiceClientMode::Existing) {
                $field->add(
                    ClientAutocompleteType::class,
                    [
                        'label' => 'label.client',
                        'placeholder' => 'invoice.client.choose',
                    ]
                );
            }
        });

        // Inline client fields (mode='new')
        $builder->addDependent('newClientName', 'clientMode', function (DependentField $field, ?InvoiceClientMode $mode): void {
            if ($mode === InvoiceClientMode::NewClient) {
                $field->add(
                    TextType::class,
                    [
                        'label' => 'client.name',
                        'allow_single_quotes' => true,
                    ]
                );
            }
        });

        $builder->addDependent('newContactFirstName', 'clientMode', function (DependentField $field, ?InvoiceClientMode $mode): void {
            if ($mode === InvoiceClientMode::NewClient) {
                $field->add(
                    TextType::class,
                    [
                        'label' => 'client.contact.first_name.label',
                        'allow_single_quotes' => true,
                    ]
                );
            }
        });

        $builder->addDependent('newContactLastName', 'clientMode', function (DependentField $field, ?InvoiceClientMode $mode): void {
            if ($mode === InvoiceClientMode::NewClient) {
                $field->add(
                    TextType::class,
                    [
                        'label' => 'client.contact.last_name.label',
                        'required' => false,
                        'allow_single_quotes' => true,
                    ]
                );
            }
        });

        $builder->addDependent('newContactEmail', 'clientMode', function (DependentField $field, ?InvoiceClientMode $mode): void {
            if ($mode === InvoiceClientMode::NewClient) {
                $field->add(
                    EmailType::class,
                    [
                        'label' => 'contact.email',
                    ]
                );
            }
        });

        $builder->add(
            'discount',
            DiscountType::class,
            [
                'required' => false,
                'label' => 'billing.discount',
                'currency' => $options['currency']
            ]
        );

        $builder->add(
            'lines',
            LiveCollectionType::class,
            [
                'entry_type' => ItemType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'required' => false,
                'entry_options' => [
                    'currency' => $options['currency'],
                ],
            ]
        );

        if ($this->featureGate->isEnabled(Feature::Products->value)) {
            // Not part of the document: choosing a product adds a line (see AddsProductLines), then clears itself.
            $builder->add('addProduct', ProductAutocompleteType::class, [
                'mapped' => false,
                'label' => false,
                'attr' => ['data-action' => 'change->live#action', 'data-live-action-param' => 'addProductLine'],
            ]);
        }

        $builder->add(
            'invoiceTaxes',
            LiveCollectionType::class,
            [
                'entry_type' => InvoiceTaxType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'required' => false,
                'by_reference' => false,
                'label' => 'billing.withholding',
                'attr' => [
                    'data-controller' => 'invoice-tax',
                ],
            ]
        );

        $dto = $options['data'] ?? new InvoiceFormDTO();

        // Generate invoice ID if not set (for new invoices)
        $data = $dto->invoiceId !== '' ? $dto->invoiceId : $this->billingIdGenerator->generate(new Invoice(), ['field' => 'invoiceId']);

        $builder->add('invoiceId', null, ['data' => $data, 'empty_data' => '', 'attr' => ['maxlength' => 255]]);

        $builder->add('terms', null, ['label' => 'invoice.terms']);
        $builder->add('notes', null, ['label' => 'invoice.notes', 'help' => 'billing.notes_help']);
        $builder->add('total', HiddenMoneyType::class, ['currency' => $options['currency']]);
        $builder->add('baseTotal', HiddenMoneyType::class, ['currency' => $options['currency']]);
        $builder->add('tax', HiddenMoneyType::class, ['currency' => $options['currency']]);
        $builder->add('invoiceDate', DateType::class, ['widget' => 'single_text', 'input' => 'datetime_immutable']);
        $builder->add('paymentTerms', EnumType::class, [
            'class' => PaymentTerms::class,
            'choice_label' => static fn (PaymentTerms $terms): string => $terms->getLabel(),
            'label' => 'invoice.payment_terms.label',
            'empty_data' => PaymentTerms::Custom->value,
        ]);
        $builder->add('due', DateType::class, ['widget' => 'single_text', 'label' => 'billing.due_date', 'required' => false, 'input' => 'datetime_immutable']);

        $builder->addDependent('users', 'client', function (DependentField $field, ?Client $client): void {
            if (! $client instanceof Client || ! $client->getId() instanceof Ulid) {
                return;
            }

            $clientId = $client->getId();
            $field->add(
                EntityType::class,
                [
                    'class' => Contact::class,
                    'constraints' => new NotBlank(),
                    'expanded' => true,
                    'multiple' => true,
                    'query_builder' => fn (EntityRepository $repo) => $repo->createQueryBuilder('c')
                        ->where('c.client = :client')
                        ->setParameter('client', $clientId, UlidType::NAME)
                        ->orderBy('c.id', SortDirection::Ascending),
                ]
            );
        });

        if ($this->featureGate->isEnabled(Feature::CustomFields->value)) {
            $builder->add('customFields', CustomFieldValueCollectionType::class, [
                'target' => CustomFieldTarget::INVOICE,
                'existing_target_id' => $options['existing_target_id'],
                'manage_persistence' => false,
            ]);
        }
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'invoice';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(
            [
                'data_class' => InvoiceFormDTO::class,
                'currency' => $this->systemConfig->getCurrency(),
                'existing_target_id' => null,
                'validation_groups' => function (FormInterface $form) {
                    $data = $form->getData();
                    $groups = ['Default'];
                    if ($data instanceof InvoiceFormDTO) {
                        if ($data->clientMode === InvoiceClientMode::NewClient) {
                            $groups[] = 'new_client';
                        } else {
                            $groups[] = 'existing_client';
                        }
                    }

                    return $groups;
                },
            ]
        )
            ->setAllowedTypes('currency', [Currency::class])
            ->setAllowedTypes('existing_target_id', [Ulid::class, 'null']);
    }
}
