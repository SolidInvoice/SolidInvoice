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
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use SolidInvoice\ClientBundle\Entity\Client;
use SolidInvoice\ClientBundle\Entity\Credit;
use SolidInvoice\ClientBundle\Repository\CreditRepository;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\InvoiceBundle\Exception\InvalidTransitionException;
use SolidInvoice\InvoiceBundle\Model\Graph;
use SolidInvoice\PaymentBundle\Entity\Payment;
use SolidInvoice\PaymentBundle\Enum\PaymentStatus;
use SolidInvoice\PaymentBundle\Repository\PaymentRepository;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\Event;
use Symfony\Component\Workflow\WorkflowInterface;
use Throwable;

class InvoiceCancelListener
{
    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly WorkflowInterface $invoiceStateMachine,
    ) {
    }

    /**
     * @template TSubject of object
     *
     * @param Event<TSubject> $event
     *
     * @throws InvalidTransitionException
     * @throws MathException
     */
    // Before WorkFlowSubscriber, which saves the new status: it has to be saved together with the credit.
    #[AsEventListener(event: 'workflow.invoice.entered', priority: 10)]
    public function onInvoiceCancelled(Event $event): void
    {
        if ($event->getTransition()?->getName() !== Graph::TRANSITION_CANCEL) {
            return;
        }

        /** @var Invoice $invoice */
        $invoice = $event->getSubject();

        /** @var EntityManagerInterface $em */
        $em = $this->registry->getManager();

        // One transaction, so the invoice is never cancelled, and a payment never marked as credit, without
        // the credit being added.
        $connection = $em->getConnection();
        $connection->beginTransaction();

        // A client that paid may be archived since, and still gets the credit.
        $filters = $em->getFilters();
        $archivable = $filters->isEnabled('archivable');

        if ($archivable) {
            $filters->suspend('archivable');
        }

        try {
            $this->lockInvoice($invoice, $em);
            $this->creditPayments($invoice, $em);
            $connection->commit();
        } catch (Throwable $exception) {
            $connection->rollBack();

            // Otherwise a later flush would still save the cancelled status.
            if ($em->isOpen() && $em->contains($invoice)) {
                $em->refresh($invoice);
            }

            throw $exception;
        } finally {
            if ($archivable) {
                $filters->restore('archivable');
            }
        }
    }

    /**
     * Locks the invoice and checks the saved status: another request may have paid or cancelled the invoice since
     * it was loaded.
     *
     * @throws InvalidTransitionException
     */
    private function lockInvoice(Invoice $invoice, EntityManagerInterface $em): void
    {
        $saved = $em->createQueryBuilder()
            ->select('i.status')
            ->from(Invoice::class, 'i')
            ->where('i.id = :id')
            ->setParameter('id', $invoice->getId(), UlidType::NAME)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getSingleResult()['status'];

        foreach ($this->invoiceStateMachine->getDefinition()->getTransitions() as $transition) {
            if ($transition->getName() === Graph::TRANSITION_CANCEL && in_array($saved->value, $transition->getFroms(), true)) {
                return;
            }
        }

        throw new InvalidTransitionException(Graph::TRANSITION_CANCEL);
    }

    /**
     * @throws MathException
     */
    private function creditPayments(Invoice $invoice, EntityManagerInterface $em): void
    {
        /** @var PaymentRepository $paymentRepository */
        $paymentRepository = $this->registry->getRepository(Payment::class);

        /** @var CreditRepository $creditRepository */
        $creditRepository = $this->registry->getRepository(Credit::class);

        // The same order as in ManualPaymentManager: the invoice, the payments, the credit.
        $payments = [];

        foreach ($invoice->getPayments() as $payment) {
            // Re-read, so a payment that was voided or credited meanwhile is not credited again.
            $em->refresh($payment, LockMode::PESSIMISTIC_WRITE);

            // The client that paid: the invoice may have moved to another one since.
            $client = $payment->getClient();

            if ($payment->getStatus() !== PaymentStatus::Captured || ! $client instanceof Client) {
                continue;
            }

            // Payments in another currency than the client's credit stay captured, so they remain on record.
            if (! $invoice->getCurrency()->equals($client->getCurrency())) {
                continue;
            }

            $payments[] = $payment;
        }

        // Always in the order of the clients, so two cancellations cannot wait for each other's credit.
        usort($payments, static fn (Payment $a, Payment $b): int => (string) $a->getClient()?->getId() <=> (string) $b->getClient()?->getId());

        foreach ($payments as $payment) {
            /** @var Client $client */
            $client = $payment->getClient();
            $em->refresh($client->getCredit(), LockMode::PESSIMISTIC_WRITE);

            $paymentRepository->updatePaymentStatus([$payment], PaymentStatus::Credit);
            $creditRepository->addCredit($client, $payment->getTotalAmount());
        }

        // After the payments: saving the invoice while they still count as paid would reduce the balance again.
        $invoice->setBalance($invoice->getTotal());
        $em->persist($invoice);

        $em->flush();
    }
}
