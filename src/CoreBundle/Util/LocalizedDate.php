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

namespace SolidInvoice\CoreBundle\Util;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use IntlDateFormatter;
use IntlDatePatternGenerator;
use Locale;
use function preg_replace;
use function str_starts_with;
use function strtr;

/**
 * Writes a date in the order the current language uses: "December 24", "24. Dezember", "12月24日".
 *
 * A fixed pattern such as "F j" only translates the month name and keeps the English order.
 *
 * @see \SolidInvoice\CoreBundle\Tests\Util\LocalizedDateTest
 */
final class LocalizedDate
{
    /**
     * @param string $skeleton The ICU fields to show, in any order, e.g. "MMMMd"
     */
    public static function pattern(string $skeleton): string
    {
        $pattern = new IntlDatePatternGenerator(Locale::getDefault())->getBestPattern($skeleton);

        return $pattern === false ? $skeleton : $pattern;
    }

    public static function format(DateTimeInterface $date, string $skeleton): string
    {
        return (string) IntlDateFormatter::formatObject($date, self::pattern($skeleton), Locale::getDefault());
    }

    /**
     * English keeps the given format() pattern as it is; other languages show the same fields in their own order.
     */
    public static function formatPhp(DateTimeInterface $date, string $format): string
    {
        if (str_starts_with(Locale::getDefault(), 'en')) {
            return CarbonImmutable::instance($date)->format($format);
        }

        $skeleton = strtr((string) preg_replace('/[^a-z]/i', '', $format), [
            'D' => 'EEE', 'l' => 'EEEE', 'd' => 'd', 'j' => 'd',
            'F' => 'MMMM', 'M' => 'MMM', 'm' => 'MM', 'n' => 'M',
            'Y' => 'y', 'y' => 'yy',
            'H' => 'H', 'G' => 'H', 'h' => 'h', 'g' => 'h', 'i' => 'mm', 's' => 'ss', 'A' => 'a', 'a' => 'a',
        ]);

        return self::format($date, $skeleton);
    }
}
