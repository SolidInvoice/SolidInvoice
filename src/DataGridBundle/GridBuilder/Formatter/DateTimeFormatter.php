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

use Carbon\CarbonImmutable;
use DateTime;
use DateTimeInterface;
use SolidInvoice\CoreBundle\Util\LocalizedDate;
use SolidInvoice\DataGridBundle\GridBuilder\Column\Column;
use SolidInvoice\DataGridBundle\GridBuilder\Column\DateTimeColumn;
use SolidWorx\Platform\PlatformBundle\Localization\UserClock;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * @see \SolidInvoice\DataGridBundle\Tests\GridBuilder\Formatter\DateTimeFormatterTest
 */
class DateTimeFormatter implements FormatterInterface
{
    public function __construct(
        private readonly UserClock $clock,
    ) {
    }

    public function format(Column $column, mixed $value): string | TranslatableMessage
    {
        if (null === $value) {
            return '';
        }

        assert($column instanceof DateTimeColumn);

        if (! $value instanceof DateTimeInterface) {
            $value = new DateTime($value);
        }

        $value = CarbonImmutable::instance($value);

        if ($column->isInUserTimezone()) {
            $value = $value->setTimezone($this->clock->timezone());
        }

        return LocalizedDate::formatPhp($value, $column->getFormat());
    }
}
