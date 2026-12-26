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

namespace SolidInvoice\DataGridBundle\GridBuilder\Formatter;

use SolidInvoice\DataGridBundle\GridBuilder\Column\Column;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Markup;

interface FormatterInterface
{
    /**
     * A string is escaped when the grid prints it. Return Markup only for HTML built here, with every value
     * in it escaped.
     */
    public function format(Column $column, mixed $value): string | Markup | TranslatableInterface;
}
