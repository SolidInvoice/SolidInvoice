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

namespace SolidInvoice\DataGridBundle\Tests\GridBuilder\Formatter;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidInvoice\DataGridBundle\GridBuilder\Column\StringColumn;
use SolidInvoice\DataGridBundle\GridBuilder\Formatter\StringFormatter;
use stdClass;
use Stringable;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use function spl_object_hash;

#[CoversClass(StringFormatter::class)]
final class StringFormatterTest extends TestCase
{
    private StringFormatter $formatter;

    protected function setUp(): void
    {
        $twig = new Environment(new ArrayLoader());
        $this->formatter = new StringFormatter($twig);
    }

    public function testFormatReturnsStringForStringColumnWithTwigFunction(): void
    {
        $column = StringColumn::new('column')->twigFunction('max');

        self::assertSame('20', (string) $this->formatter->format($column, [10, 20]));
    }

    public function testFormatReturnsStringForStringableObject(): void
    {
        $column = StringColumn::new('column');
        $object = new class() {
            public function __toString(): string
            {
                return 'value';
            }
        };

        self::assertSame('value', (string) $this->formatter->format($column, $object));
    }

    public function testFormatReturnsStringForClassImplementsStringableObject(): void
    {
        $column = StringColumn::new('column');
        $object = new class() implements Stringable {
            public function __toString(): string
            {
                return 'value';
            }
        };

        self::assertSame('value', (string) $this->formatter->format($column, $object));
    }

    public function testFormatReturnsObjectHashForObjectWithoutToString(): void
    {
        $column = StringColumn::new('column');
        $object = new stdClass();

        self::assertSame(spl_object_hash($object), (string) $this->formatter->format($column, $object));
    }

    public function testFormatReturnsStringForNumericValue(): void
    {
        $column = StringColumn::new('column');

        self::assertSame('123', (string) $this->formatter->format($column, 123));
    }

    public function testFormatReturnsStringForBooleanValue(): void
    {
        $column = StringColumn::new('column');

        self::assertSame('true', (string) $this->formatter->format($column, true));
        self::assertSame('false', (string) $this->formatter->format($column, false));
    }

    public function testFormatReturnsEmptyStringForNullValue(): void
    {
        $column = StringColumn::new('column');

        self::assertSame('', (string) $this->formatter->format($column, null));
    }
}
