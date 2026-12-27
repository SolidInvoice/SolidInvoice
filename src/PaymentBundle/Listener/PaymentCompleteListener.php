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

namespace SolidInvoice\PaymentBundle\Listener;

use Brick\Math\Exception\MathException;
use Doctrine\Persistence\ManagerRegistry;
use Generator;
use Money\Money;
use SolidInvoice\ClientBundle\Entity\Client;
use SolidInvoice\ClientBundle\Entity\Credit;
use SolidInvoice\CoreBundle\Response\FlashResponse;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\InvoiceBundle\Model\Graph;
use SolidInvoice\MoneyBundle\Formatter\MoneyFormatterInterface;
use SolidInvoice\PaymentBundle\Entity\Payment;
use SolidInvoice\PaymentBundle\Enum\PaymentStatus;
use SolidInvoice\PaymentBundle\Event\PaymentCompleteEvent;
use SolidInvoice\PaymentBundle\Event\PaymentEvents;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @see \SolidInvoice\PaymentBundle\Tests\Listener\PaymentCompleteListenerTest
 */
class PaymentCompleteListener
{
    public function __construct(
        private readonly WorkflowInterface $invoiceStateMachine,
        private readonly ManagerRegistry $registry,
        private readonly RouterInterface $router,
        private readonly TranslatorInterface $translator,
        private readonly MoneyFormatterInterface $moneyFormatter,
        private readonly Security $security,
    ) {
    }

    /**
     * @throws MathException
     */
    #[AsEventListener(event: PaymentEvents::PAYMENT_COMPLETE)]
    public function onPaymentComplete(PaymentCompleteEvent $event): void
    {
        $payment = $event->getPayment();
        $status = $payment->getStatus()?->value ?? '';

        if ('credit' === $payment->getMethod()?->getGatewayName()) {
            $creditRepository = $this->registry->getRepository(Credit::class);
            $creditRepository->deductCredit(
                $payment->getClient(),
                $payment->getTotalAmount(),
            );
        }

        if (($invoice = $event->getPayment()->getInvoice()) instanceof Invoice) {
            $em = $this->registry->getManager();
            $warning = null;

            if (PaymentStatus::Captured->value === $status && $em->getRepository(Invoice::class)->isFullyPaid($invoice)) {
                $this->invoiceStateMachine->apply($invoice, Graph::TRANSITION_PAY);
                $warning = $this->overpaymentWarning($invoice);
            } else {
                $paymentRepository = $this->registry->getRepository(Payment::class);
                $invoiceTotal = $invoice->getTotal();
                $totalPaid = $paymentRepository->getTotalPaidForInvoice($invoice);
                $invoice->setBalance($invoiceTotal->toBigDecimal()->minus($totalPaid));

                $em = $this->registry->getManager();
                $em->persist($invoice);
                $em->flush();
            }

            $router = $this->router;

            $event->setResponse(
                new class($router->generate('_view_invoice_external', ['uuid' => $invoice->getUuid()]), $status, $warning) extends RedirectResponse implements FlashResponse {
                    public function __construct(
                        string $route,
                        private readonly string $paymentStatus,
                        private readonly ?string $warning,
                    ) {
                        parent::__construct($route);
                    }

                    public function getFlash(): Generator
                    {
                        yield from PaymentCompleteListener::addFlashMessage($this->paymentStatus);

                        if ($this->warning !== null) {
                            yield self::FLASH_WARNING => $this->warning;
                        }
                    }
                }
            );
        }
    }

    /**
     * InvoicePaidListener credits an overpayment only when the client's credit is in the invoice's
     * currency. Otherwise nothing happens to the extra amount until somebody acts on it, so say so.
     *
     * @throws MathException
     */
    private function overpaymentWarning(Invoice $invoice): ?string
    {
        $client = $invoice->getClient();

        if (! $client instanceof Client || $invoice->canUseClientCredit()) {
            return null;
        }

        $excess = $this->registry->getRepository(Payment::class)
            ->getTotalPaidForInvoice($invoice)
            ->toBigDecimal()
            ->minus($invoice->getTotal())
            ->toBigInteger();

        if (! $excess->isPositive()) {
            return null;
        }

        $amount = $this->moneyFormatter->format(new Money((string) $excess, $invoice->getCurrency()));

        // Whoever pays through the public link cannot refund it, or see the client's credit.
        if (! $this->security->getUser() instanceof UserInterface) {
            return $this->translator->trans('payment.flash.overpayment_contact_sender', ['%amount%' => $amount]);
        }

        return $this->translator->trans('payment.flash.overpayment_not_credited', [
            '%amount%' => $amount,
            '%credit_currency%' => $client->getCurrency()->getCode(),
        ]);
    }

    public static function addFlashMessage(string $status): Generator
    {
        match ($status) {
            PaymentStatus::Captured->value => yield FlashResponse::FLASH_SUCCESS => 'payment.flash.status.success',
            PaymentStatus::Cancelled->value => yield FlashResponse::FLASH_INFO => 'payment.flash.status.cancelled',
            PaymentStatus::Credit->value => yield FlashResponse::FLASH_INFO => 'payment.flash.status.credit',
            PaymentStatus::Pending->value => yield FlashResponse::FLASH_WARNING => 'payment.flash.status.pending',
            PaymentStatus::Expired->value => yield FlashResponse::FLASH_DANGER => 'payment.flash.status.expired',
            PaymentStatus::Failed->value => yield FlashResponse::FLASH_DANGER => 'payment.flash.status.failed',
            PaymentStatus::New->value => yield FlashResponse::FLASH_INFO => 'payment.flash.status.new',
            PaymentStatus::Suspended->value => yield FlashResponse::FLASH_WARNING => 'payment.flash.status.suspended',
            PaymentStatus::Authorized->value => yield FlashResponse::FLASH_INFO => 'payment.flash.status.authorized',
            PaymentStatus::Refunded->value => yield FlashResponse::FLASH_WARNING => 'payment.flash.status.refunded',
            PaymentStatus::Unknown->value => yield FlashResponse::FLASH_WARNING => 'payment.flash.status.unconfirmed',
            // Reached only by a value that is not a PaymentStatus at all. That is a
            // genuine error, and the only one left in this map.
            default => yield FlashResponse::FLASH_DANGER => 'payment.flash.status.unknown',
        };
    }
}
