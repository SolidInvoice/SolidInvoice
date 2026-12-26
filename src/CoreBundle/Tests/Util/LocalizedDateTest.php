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

use Carbon\CarbonImmutable;
use Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidInvoice\CoreBundle\Util\LocalizedDate;

final class LocalizedDateTest extends TestCase
{
    private string $locale;

    protected function setUp(): void
    {
        $this->locale = Locale::getDefault();
    }

    protected function tearDown(): void
    {
        Locale::setDefault($this->locale);
    }

    #[DataProvider('dates')]
    public function testTheDateFollowsTheOrderOfTheLanguage(string $locale, string $monthAndDay, string $gridColumn): void
    {
        Locale::setDefault($locale);
        $date = CarbonImmutable::parse('2026-03-05 14:30:00 UTC');

        self::assertSame($monthAndDay, LocalizedDate::format($date, 'MMMMd'));
        self::assertSame($gridColumn, LocalizedDate::formatPhp($date, 'd F Y'));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function dates(): iterable
    {
        yield 'English' => ['en', 'March 5', '05 March 2026'];
        yield 'German' => ['de', '5. März', '5. März 2026'];
        yield 'Japanese' => ['ja', '3月5日', '2026年3月5日'];
        yield 'Brazilian Portuguese' => ['pt_BR', '5 de março', '5 de março de 2026'];
    }
}
