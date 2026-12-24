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

namespace SolidInvoice\InvoiceBundle\Listener\Mailer;

use SolidInvoice\ClientBundle\Repository\ClientRepository;
use SolidInvoice\CoreBundle\Templates\BillingTemplateResolver;
use SolidInvoice\InvoiceBundle\Email\InvoiceEmail;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Event\MessageEvent;

/**
 * Swaps the invoice email body to the company's custom design template.
 * Runs at a positive priority so the template is set before the mailer's
 * body renderer (priority 0) turns it into HTML.
 *
 * @see \SolidInvoice\InvoiceBundle\Tests\Listener\Mailer\InvoiceEmailTemplateListenerTest
 */
readonly class InvoiceEmailTemplateListener
{
    public function __construct(
        private BillingTemplateResolver $templateResolver,
        private ClientRepository $clientRepository,
    ) {
    }

    #[AsEventListener(event: MessageEvent::class, priority: 100)]
    public function __invoke(MessageEvent $event): void
    {
        $message = $event->getMessage();

        if (! $message instanceof InvoiceEmail) {
            return;
        }

        $invoice = $message->getInvoice();
        $this->clientRepository->initializeArchived($invoice->getClient());
        $this->templateResolver->applyToEmail($message, $invoice);
    }
}
