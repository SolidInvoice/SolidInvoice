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

namespace SolidInvoice\InvoiceBundle\Listener;

use Brick\Math\Exception\MathException;
use Doctrine\Persistence\ManagerRegistry;
use SolidInvoice\ClientBundle\Entity\Client;
use SolidInvoice\ClientBundle\Entity\Credit;
use SolidInvoice\ClientBundle\Repository\CreditRepository;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\PaymentBundle\Entity\Payment;
use SolidInvoice\PaymentBundle\Enum\PaymentStatus;
use SolidInvoice\PaymentBundle\Repository\PaymentRepository;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\Event;

class InvoiceCancelListener
{
    public function __construct(
        private readonly ManagerRegistry $registry,
    ) {
    }

    /**
     * @template TSubject of object
     *
     * @param Event<TSubject> $event
     *
     * @throws MathException
     */
    #[AsEventListener(event: 'workflow.invoice.entered.cancelled')]
    public function onInvoiceCancelled(Event $event): void
    {
        /** @var Invoice $invoice */
        $invoice = $event->getSubject();

        /** @var PaymentRepository $paymentRepository */
        $paymentRepository = $this->registry->getRepository(Payment::class);

        $em = $this->registry->getManager();

        /** @var CreditRepository $creditRepository */
        $creditRepository = $this->registry->getRepository(Credit::class);

        foreach ($invoice->getPayments() as $payment) {
            // The client that paid: the invoice may have moved to another one since.
            $client = $payment->getClient();

            if ($payment->getStatus() !== PaymentStatus::Captured || ! $client instanceof Client) {
                continue;
            }

            // Payments in another currency than the client's credit stay captured, so they remain on record.
            if (! $invoice->getCurrency()->equals($client->getCurrency())) {
                continue;
            }

            $paymentRepository->updatePaymentStatus([$payment], PaymentStatus::Credit);
            $creditRepository->addCredit($client, $payment->getTotalAmount());
        }

        // After the payments: saving the invoice while they still count as paid would reduce the balance again.
        $invoice->setBalance($invoice->getTotal());
        $em->persist($invoice);

        $em->flush();
    }
}
