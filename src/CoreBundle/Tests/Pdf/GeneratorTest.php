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

namespace SolidInvoice\CoreBundle\Tests\Pdf;

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery as M;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SolidInvoice\CoreBundle\Pdf\Generator;

final class GeneratorTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function testGenerate(): void
    {
        $logger = M::mock(LoggerInterface::class);

        $logger->expects('debug')
            ->times(5)
            ->withAnyArgs();

        $generator = new Generator(sys_get_temp_dir(), $logger);
        $output = $generator->generate('<body>Hello World</body>');
        self::assertStringStartsWith('%PDF-', $output);
    }

    public function testEveryScriptGetsAFontThatHasIt(): void
    {
        $output = new Generator(sys_get_temp_dir(), new NullLogger())
            ->generate('<html lang="en"><body>請求書 청구서 इनवॉइस <b>চালান</b></body></html>');

        // Han and Hangul, Hindi, and Bengali, whose letters FreeSerif's own bold file lacks.
        self::assertStringContainsString('Sun-ExtA', $output);
        self::assertStringContainsString('UnBatang', $output);
        self::assertStringContainsString('FreeSerif', $output);
        self::assertStringNotContainsString('FreeSerifBold', $output);
    }

    public function testCanPrintPdf(): void
    {
        $generator = new Generator(sys_get_temp_dir(), new NullLogger());

        if (\extension_loaded('mbstring') && \extension_loaded('gd')) {
            self::assertTrue($generator->canPrintPdf());
        } else {
            self::assertFalse($generator->canPrintPdf());
        }
    }
}
