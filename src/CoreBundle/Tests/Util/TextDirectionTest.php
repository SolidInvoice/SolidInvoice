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

namespace SolidInvoice\CoreBundle\Tests\Util;

use PHPUnit\Framework\TestCase;
use SolidInvoice\CoreBundle\Util\TextDirection;

final class TextDirectionTest extends TestCase
{
    public function testArabicReadsFromRightToLeft(): void
    {
        self::assertSame('rtl', TextDirection::of('ar'));
        self::assertSame('rtl', TextDirection::of('ar_AE'));
        self::assertSame('ltr', TextDirection::of('en'));
        self::assertSame('ltr', TextDirection::of('zh_TW'));
    }

    public function testOnlyARightToLeftDocumentIsMirrored(): void
    {
        $body = '<body><td align="right" style="text-align: right; padding-left: 8px">Turn left, then right</td></body>';

        self::assertSame('<html lang="en" dir="ltr">' . $body, TextDirection::mirrorDocument('<html lang="en" dir="ltr">' . $body));
        self::assertSame(
            '<html lang="ar" dir="rtl"><body><td align="left" style="text-align: left; padding-right: 8px">Turn left, then right</td></body>',
            TextDirection::mirrorDocument('<html lang="ar" dir="rtl">' . $body),
        );
    }

    public function testShorthandsLetterSpacingAndMinusSigns(): void
    {
        self::assertSame(
            '<td style="padding: 4px 0 2px 16px; letter-spacing: 0; margin: 8px 0"> <span dir="ltr">-$5.00</span></td>',
            TextDirection::mirror('<td style="padding: 4px 16px 2px 0; letter-spacing: 2px; margin: 8px 0"> -$5.00</td>'),
        );
    }
}
