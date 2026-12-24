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

namespace SolidInvoice\CoreBundle\Tests\Notification\Fact;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidInvoice\CoreBundle\Notification\Fact\InstalledAtFact;

final class InstalledAtFactTest extends TestCase
{
    public function testTheInstallDateIsAUnixTimestampString(): void
    {
        self::assertSame(['installed_at' => '1764000000'], new InstalledAtFact('2025-11-24T16:00:00+00:00')->provide());
        self::assertSame(['installed_at' => '1764000000'], new InstalledAtFact('2025-11-24T18:00:00+02:00')->provide());
    }

    #[DataProvider('unusable')]
    public function testItIsOmittedWhenMissingOrUnparsable(?string $installed): void
    {
        self::assertSame([], new InstalledAtFact($installed)->provide());
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function unusable(): iterable
    {
        yield 'not installed' => [null];
        yield 'empty' => [''];
        yield 'garbage' => ['yesterday-ish'];
        yield 'not ATOM' => ['2025-11-24 16:00:00'];
    }
}
