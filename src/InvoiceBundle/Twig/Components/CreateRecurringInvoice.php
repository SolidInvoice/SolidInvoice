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

namespace SolidInvoice\InvoiceBundle\Twig\Components;

use Brick\Math\Exception\MathException;
use SolidInvoice\ClientBundle\Entity\Client;
use SolidInvoice\ClientBundle\Entity\Contact;
use SolidInvoice\ClientBundle\Repository\ClientRepository;
use SolidInvoice\CoreBundle\Billing\TotalCalculator;
use SolidInvoice\CoreBundle\Twig\Components\ReordersLines;
use SolidInvoice\InvoiceBundle\Entity\RecurringInvoice;
use SolidInvoice\InvoiceBundle\Enum\PaymentTerms;
use SolidInvoice\InvoiceBundle\Form\Type\RecurringInvoiceType;
use SolidInvoice\ProductBundle\Repository\ProductRepository;
use SolidInvoice\ProductBundle\Twig\Components\AddsProductLines;
use SolidInvoice\SettingsBundle\SystemConfig;
use SolidInvoice\TaxBundle\Repository\TaxRepository;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PreReRender;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\LiveCollectionTrait;
use Symfony\UX\TwigComponent\Attribute\ExposeInTemplate;
use Symfony\UX\TwigComponent\Attribute\PostMount;

/**
 * @see \SolidInvoice\InvoiceBundle\Tests\Twig\Components\CreateRecurringInvoiceTest
 */
#[AsLiveComponent]
final class CreateRecurringInvoice extends AbstractController
{
    use DefaultActionTrait;
    use LiveCollectionTrait;
    use AddsProductLines;
    use ReordersLines;

    #[LiveProp(writable: true, fieldName: 'formData')]
    public RecurringInvoice $invoice;

    #[LiveProp(writable: true)]
    public bool $isEdit = false;

    #[LiveProp(writable: true)]
    public ?string $previousClientId = null;

    public function __construct(
        private readonly ClientRepository $clientRepository,
        private readonly TotalCalculator $totalCalculator,
        private readonly TaxRepository $taxRepository,
        private readonly ProductRepository $productRepository,
        private readonly FeatureGate $featureGate,
        private readonly SystemConfig $systemConfig,
    ) {
    }

    #[PostMount]
    public function trackClient(): void
    {
        $this->previousClientId = $this->invoice->getClient()?->getId()?->toString();
    }

    /**
     * Choosing a different client selects all of its contacts and, on a new schedule, its payment terms.
     * Priority 10 runs this before the form is submitted, so the new values are part of it.
     */
    #[PreReRender(priority: 10)]
    public function applyClientDefaults(): void
    {
        $clientId = $this->formValues['client'] ?? null;

        if ($clientId === null || $clientId === '' || $clientId === $this->previousClientId) {
            return;
        }

        $this->previousClientId = $clientId;
        $client = $this->clientRepository->find($clientId);

        $this->formValues['users'] = $client instanceof Client
            ? $client->getContacts()->map(static fn (Contact $contact): string => (string) $contact->getId())->getValues()
            : [];

        if (! $this->isEdit) {
            $this->formValues['paymentTerms'] = PaymentTerms::forClient($client, $this->systemConfig)->value;
        }
    }

    /**
     * @throws MathException
     */
    #[PreReRender]
    public function preRender(): void
    {
        $this->totalCalculator->calculateTotals($this->invoice);
    }

    /**
     * @return FormInterface<mixed>
     */
    protected function instantiateForm(): FormInterface
    {
        $options = [];

        if (($this->formValues['client'] ?? '') !== '') {
            $client = $this->clientRepository->find($this->formValues['client']);
            $options['currency'] = $client?->getCurrency();
        }

        return $this->createForm(RecurringInvoiceType::class, $this->invoice, $options);
    }

    #[LiveAction]
    public function clearClient(): void
    {
        $this->formValues['client'] = null;
        $this->formValues['users'] = [];
        $this->previousClientId = null;
    }

    #[ExposeInTemplate]
    public function hasTax(): bool
    {
        return $this->taxRepository->taxRatesConfigured();
    }
}
