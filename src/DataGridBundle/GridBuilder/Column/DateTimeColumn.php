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

namespace SolidInvoice\DataGridBundle\GridBuilder\Column;

use Override;

/**
 * @see \SolidInvoice\DataGridBundle\Tests\GridBuilder\Column\DateTimeColumnTest
 */
class DateTimeColumn extends Column
{
    #[Override]
    public static function new(string $field): static
    {
        return parent::new($field)
            ->cellClass('col-date');
    }

    private string $format = 'Y-m-d H:i:s';

    private bool $userTimezone = false;

    public function format(string $format): self
    {
        $this->format = $format;
        return $this;
    }

    public function getFormat(): string
    {
        return $this->format;
    }

    /**
     * Show the value in the signed-in user's timezone. Only for moments in time ("created"): a
     * calendar date ("due") is stored as midnight UTC, and converting it can move it by a day.
     */
    public function inUserTimezone(): static
    {
        $this->userTimezone = true;
        return $this;
    }

    public function isInUserTimezone(): bool
    {
        return $this->userTimezone;
    }
}
