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

namespace SolidInvoice\TaxBundle\Tests\Form\Type;

use PHPUnit\Framework\TestCase;
use SolidInvoice\TaxBundle\Entity\LineTax;
use SolidInvoice\TaxBundle\Entity\Tax;
use SolidInvoice\TaxBundle\Form\Type\LineTaxType;

final class LineTaxTypeTest extends TestCase
{
    public function testNullIsEmpty(): void
    {
        self::assertTrue(LineTaxType::isEmptyEntry(null));
    }

    public function testLineTaxWithoutTaxOrSnapshotIsEmpty(): void
    {
        self::assertTrue(LineTaxType::isEmptyEntry(new LineTax()));
    }

    public function testLineTaxWithSelectedTaxIsNotEmpty(): void
    {
        $tax = new Tax();
        $tax->setName('VAT');
        $tax->setRate(15.0);

        self::assertFalse(LineTaxType::isEmptyEntry((new LineTax())->setTax($tax)));
    }

    public function testLineTaxWithSnapshotButDeletedTaxIsNotEmpty(): void
    {
        $lineTax = new LineTax();
        $lineTax->setNameSnapshot('VAT');

        self::assertFalse(LineTaxType::isEmptyEntry($lineTax));
    }
}
