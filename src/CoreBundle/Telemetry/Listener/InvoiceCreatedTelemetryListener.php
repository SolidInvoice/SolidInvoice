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

namespace SolidInvoice\CoreBundle\Telemetry\Listener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use SolidInvoice\CoreBundle\Telemetry\Telemetry;
use SolidInvoice\CoreBundle\Telemetry\TelemetryEvent;
use SolidInvoice\InvoiceBundle\Entity\Invoice;

/**
 * Listens on the entity rather than INVOICE_POST_CREATE: only InvoiceManager::create()
 * dispatches that event, and invoices created in the web UI are persisted without it.
 *
 * @see \SolidInvoice\CoreBundle\Tests\Telemetry\Listener\InvoiceCreatedTelemetryListenerTest
 */
#[AsEntityListener(event: Events::postPersist, entity: Invoice::class)]
final readonly class InvoiceCreatedTelemetryListener
{
    public function __construct(
        private Telemetry $telemetry,
    ) {
    }

    public function postPersist(Invoice $invoice): void
    {
        $this->telemetry->event(TelemetryEvent::InvoiceCreated);
    }
}
