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

namespace SolidInvoice\PaymentBundle\Twig\Components;

use Exception;
use Payum\Core\Storage\StorageInterface;
use SolidInvoice\CoreBundle\Response\FlashResponse;
use SolidInvoice\PaymentBundle\Entity\PaymentMethod;
use SolidInvoice\PaymentBundle\Exception\InvalidGatewayException;
use SolidInvoice\PaymentBundle\Factory\PaymentFactories;
use SolidInvoice\PaymentBundle\Form\Type\PaymentMethodType;
use SolidInvoice\PaymentBundle\Gateway\GatewayInfo;
use SolidInvoice\PaymentBundle\Gateway\GatewayMetadataProvider;
use SolidInvoice\PaymentBundle\Repository\PaymentMethodRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Uid\Ulid;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\TwigComponent\Attribute\ExposeInTemplate;
use function assert;

/**
 * @see \SolidInvoice\PaymentBundle\Tests\Twig\Components\PaymentSettingsTest
 */
#[AsLiveComponent]
final class PaymentSettings extends AbstractController
{
    use DefaultActionTrait;
    use ComponentWithFormTrait;

    public function __construct(
        private readonly PaymentFactories $factories,
        private readonly PaymentMethodRepository $repository,
        // Reads and writes the credentials encrypted; the repository would store them as plain text.
        #[Autowire(service: 'payum.dynamic_gateways.encrypted_config_storage')]
        private readonly StorageInterface $storage,
        private readonly RequestStack $requestStack,
        private readonly GatewayMetadataProvider $metadata
    ) {
    }

    #[LiveProp(writable: true, updateFromParent: true, url: true)]
    public string $method = '';

    #[LiveProp(writable: true)]
    public ?bool $showDeleteConfirmation = false;

    #[ExposeInTemplate]
    public function paymentMethod(): PaymentMethod
    {
        $paymentMethod = $this->storage->findBy(['gatewayName' => $this->method])[0] ?? null;

        if (! $paymentMethod instanceof PaymentMethod) {
            try {
                $paymentMethod = new PaymentMethod();
                $paymentMethod->setFactoryName($this->factories->getFactory($this->method));
                $paymentMethod->setInternal($this->factories->isOffline($this->method));
            } catch (InvalidGatewayException) {
                throw $this->createNotFoundException(sprintf('Payment gateway "%s" not found', $this->method));
            }
        }

        return $paymentMethod;
    }

    /**
     * Presentation metadata (display name, icon, setup instructions, …) for the
     * gateway being configured. New setups resolve by the gateway type name
     * (e.g. "stripe_checkout"); saved methods fall back to their Payum factory.
     */
    #[ExposeInTemplate]
    public function gatewayInfo(): GatewayInfo
    {
        $info = $this->metadata->find($this->method);

        if ($info instanceof GatewayInfo) {
            return $info;
        }

        return $this->metadata->get($this->paymentMethod()->getFactoryName() ?? $this->method);
    }

    /**
     * @throws Exception
     * @return FormInterface<mixed>
     */
    protected function instantiateForm(): FormInterface
    {
        $paymentMethod = $this->paymentMethod();
        $factory = $paymentMethod->getFactoryName();

        try {
            $config = $this->factories->getForm($factory);
        } catch (InvalidGatewayException) {
            throw $this->createNotFoundException(sprintf('Payment gateway form for "%s" not found', $factory));
        }

        return $this->createForm(
            PaymentMethodType::class,
            $paymentMethod,
            [
                'config' => $config,
                'internal' => $factory === 'offline',
            ]
        );
    }

    #[LiveAction]
    public function save(): Response
    {
        $this->submitForm();
        $form = $this->getForm();
        // If form is not valid, redirect back to show validation errors
        if (! $form->isValid()) {
            $session = $this->requestStack->getSession();
            assert($session instanceof Session);

            $session->getFlashBag()->add(FlashResponse::FLASH_ERROR, 'payment.method.validation_errors');

            return $this->redirectToRoute('_payment_settings_index', ['selectedGateway' => $this->method]);
        }

        /** @var PaymentMethod $paymentMethod */
        $paymentMethod = $form->getData();
        // Only set gateway name for new payment methods
        if ($paymentMethod->getId() === null) {
            $gatewayName = new AsciiSlugger()
                ->slug($paymentMethod->getName())
                ->lower()
                ->toString();

            // Validate gateway name to prevent XSS - only allow alphanumeric, hyphens, and underscores
            if (! preg_match('/^[a-z0-9_-]+$/', $gatewayName)) {
                $session = $this->requestStack->getSession();
                assert($session instanceof Session);

                $session->getFlashBag()->add(FlashResponse::FLASH_ERROR, 'payment.method.invalid_gateway_name');

                return $this->redirectToRoute('_payment_settings_index', ['selectedGateway' => $this->method]);
            }

            $paymentMethod->setGatewayName($gatewayName);
        }

        $this->storage->update($paymentMethod);

        $session = $this->requestStack->getSession();
        assert($session instanceof Session);
        $session->getFlashBag()->add(FlashResponse::FLASH_SUCCESS, 'payment.method.updated');
        return $this->redirectToRoute('_payment_settings_index');
    }

    #[LiveAction]
    public function showDeleteConfirmation(): void
    {
        $this->showDeleteConfirmation = true;
    }

    #[LiveAction]
    public function cancelDelete(): void
    {
        $this->showDeleteConfirmation = false;
    }

    #[LiveAction]
    public function confirmDelete(): Response
    {
        $session = $this->requestStack->getSession();
        assert($session instanceof Session);
        $paymentMethod = $this->paymentMethod();
        // Check if the payment method exists in the database
        if (! $paymentMethod->getId() instanceof Ulid) {
            $session->getFlashBag()->add(FlashResponse::FLASH_ERROR, 'payment.method.not_found');

            return $this->redirectToRoute('_payment_settings_index');
        }

        if (count($paymentMethod->getPayments()) > 0) {
            $session->getFlashBag()->add(FlashResponse::FLASH_ERROR, 'payment.method.delete_has_payments');

            return $this->redirectToRoute('_payment_settings_index');
        }

        $this->repository->delete($paymentMethod);
        $session->getFlashBag()->add(FlashResponse::FLASH_INFO, 'payment.method.deleted');
        return $this->redirectToRoute('_payment_settings_index');
    }
}
