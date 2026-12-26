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

namespace SolidInvoice\CoreBundle\Pdf;

use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\MpdfException;
use Mpdf\Output\Destination;
use Psr\Log\LoggerInterface;
use SolidInvoice\CoreBundle\Util\TextDirection;

/**
 * @see \SolidInvoice\CoreBundle\Tests\Pdf\GeneratorTest
 */
class Generator
{
    public function __construct(
        private readonly string $cacheDir,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @throws MpdfException
     */
    public function generate(string $html): string
    {
        $mpdf = new Mpdf([
            'tempDir' => $this->cacheDir . '/pdf',
            'margin_left' => 15,
            'margin_right' => 15,
            'margin_top' => 20,
            'margin_bottom' => 25,
            'margin_header' => 10,
            'margin_footer' => 10,
            'default_font' => 'helvetica',
            // The default font has no Chinese, Japanese, Korean, Hindi or Bengali letters: mPDF
            // picks a font that has them for each run of text in such a script.
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'languageToFont' => new LanguageToFont(),
            'fontdata' => new FontVariables()->getDefaults()['fontdata'] + [
                // FreeSerif's bold file lacks Bengali, so this family has none and mPDF thickens the regular one.
                LanguageToFont::BENGALI => ['R' => 'FreeSerif.ttf', 'useOTL' => 0xFF, 'useKashida' => 75],
            ],
        ]);

        $mpdf->allow_charset_conversion = false;
        $mpdf->showWatermarkText = true;
        $mpdf->SetDisplayMode('fullpage');
        $mpdf->SetProtection(['print']);
        $mpdf->setLogger($this->logger);

        $language = preg_match('/<html\b[^>]*\blang="([\w-]+)"/', $html, $match) === 1 ? $match[1] : 'en';
        [$coreFont, $font] = new LanguageToFont()->getLanguageOptions($language, false);

        // The watermark is a single text in a single font: nothing picks another one for its script.
        if (! $coreFont && $font !== '') {
            $mpdf->watermark_font = $font;
        }

        if (preg_match('/^(bn|hi)\b/', $language) === 1) {
            // The letters of a word hang from one line, which letter-spacing cuts up.
            $html = (string) preg_replace('/letter-spacing:[^;"}]*/i', 'letter-spacing: 0', $html);
        }

        if ($language === 'tr') {
            // mPDF would capitalise the Turkish i as I instead of İ, which is another letter.
            $html = (string) preg_replace('/text-transform:\s*uppercase/i', 'text-transform: none', $html);
        }

        $mpdf->WriteHTML(TextDirection::mirrorDocument($html));

        return $mpdf->Output(null, Destination::STRING_RETURN);
    }

    public function canPrintPdf(): bool
    {
        return \extension_loaded('mbstring') && \extension_loaded('gd');
    }
}
