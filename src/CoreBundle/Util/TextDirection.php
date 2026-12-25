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

use function explode;
use function in_array;
use function preg_match;
use function preg_replace;
use function preg_replace_callback;
use function str_replace;

/**
 * PDFs and emails are laid out with inline "left" and "right" styles, which a right-to-left page
 * does not mirror on its own.
 *
 * @see \SolidInvoice\CoreBundle\Tests\Util\TextDirectionTest
 */
final class TextDirection
{
    private const array RIGHT_TO_LEFT = ['ar', 'fa', 'he', 'ur'];

    public static function of(string $locale): string
    {
        return in_array(explode('-', str_replace('_', '-', $locale))[0], self::RIGHT_TO_LEFT, true) ? 'rtl' : 'ltr';
    }

    /**
     * Swaps left and right in a document's styles when its <html> tag says it is right-to-left.
     */
    public static function mirrorDocument(string $html): string
    {
        return preg_match('/<html\b[^>]*\bdir="rtl"/i', $html) === 1 ? self::mirror($html) : $html;
    }

    public static function mirror(string $html): string
    {
        $html = (string) preg_replace(
            [
                // top right bottom left
                '/\b((?:padding|margin):\s*[^\s;"]+) ([^\s;"]+) ([^\s;"]+) ([^\s;"]+)/i',
                // Arabic letters are joined: spacing them out tears words apart.
                '/letter-spacing:[^;"}]*/i',
                // Keeps the sign of "-$5.00" and "#INV-1" in front of the number.
                '/>(\s*)([-−#][^\s<>]*\d[^\s<>]*)(\s*)</u',
            ],
            ['$1 $4 $3 $2', 'letter-spacing: 0', '>$1<span dir="ltr">$2</span>$3<'],
            $html,
        );

        return (string) preg_replace_callback(
            '/(\btext-align:\s*|\bfloat:\s*|\b(?:margin|padding|border)-|<t[dhr]\b[^>]*\balign=")(left|right)\b/i',
            static fn (array $match): string => $match[1] . ($match[2] === 'left' ? 'right' : 'left'),
            $html,
        );
    }
}
