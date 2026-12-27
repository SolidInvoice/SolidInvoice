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

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Doctrine\Persistence\ManagerRegistry;
use SolidInvoice\ClientBundle\Entity\Client;
use SolidInvoice\ClientBundle\Entity\Credit;
use SolidInvoice\ClientBundle\Repository\CreditRepository;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\PaymentBundle\Entity\Payment;
use SolidInvoice\PaymentBundle\Repository\PaymentRepository;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\Event;

class InvoicePaidListener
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
    #[AsEventListener(event: 'workflow.invoice.entered.paid')]
    public function onInvoicePaid(Event $event): void
    {
        /** @var Invoice $invoice */
        $invoice = $event->getSubject();

        $em = $this->registry->getManager();

        /** @var PaymentRepository $paymentRepository */
        $paymentRepository = $em->getRepository(Payment::class);

        $em->persist($invoice);

        $totalPaid = $paymentRepository->getTotalPaidForInvoice($invoice)
            ->toBigDecimal();

        $credited = BigDecimal::zero();

        // Without a currency conversion, an excess in another currency than the credit's cannot be credited.
        if ($totalPaid->isGreaterThan($invoice->getTotal()) && $invoice->canUseClientCredit()) {
            /** @var Client $client */
            $client = $invoice->getClient();

            /** @var CreditRepository $creditRepository */
            $creditRepository = $em->getRepository(Credit::class);
            $credited = $totalPaid->minus($invoice->getTotal());
            $creditRepository->addCredit($client, $credited);
        }

        // Voiding a payment takes back this amount, also when the client's currency has changed by then.
        $invoice->setCreditedOverpayment($credited);

        $em->flush();
    }
}
