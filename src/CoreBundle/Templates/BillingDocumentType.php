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

namespace SolidInvoice\CoreBundle\Templates;

use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\QuoteBundle\Entity\Quote;

enum BillingDocumentType: string
{
    case Invoice = 'invoice';
    case Quote = 'quote';

    public static function forDocument(Invoice | Quote $document): self
    {
        return $document instanceof Quote ? self::Quote : self::Invoice;
    }

    public function twigNamespace(): string
    {
        return match ($this) {
            self::Invoice => '@SolidInvoiceInvoice',
            self::Quote => '@SolidInvoiceQuote',
        };
    }
}
