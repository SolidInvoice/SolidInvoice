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

namespace SolidInvoice\CoreBundle\Tests\Twig\Extension;

use Locale;
use PHPUnit\Framework\TestCase;
use SolidInvoice\CoreBundle\Twig\Extension\LocaleExtension;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class LocaleExtensionTest extends TestCase
{
    public function testAnArabicDocumentIsMarkedAndMirrored(): void
    {
        self::assertSame('<html lang="ar" dir="rtl"><p style="text-align: left">', $this->render('ar'));
        self::assertSame('<html lang="pt-BR" dir="ltr"><p style="text-align: right">', $this->render('pt_BR'));
    }

    public function testCapitalsFollowTheLanguage(): void
    {
        self::assertSame('VADESİ GEÇTİ', $this->twig('tr', "{{ 'Vadesi geçti'|upper_text }}"));
        self::assertSame('ÉCHÉANCE LIMITE', $this->twig('fr', "{{ 'Échéance limite'|upper_text }}"));
    }

    public function testDatePatternFollowsTheLanguage(): void
    {
        $locale = Locale::getDefault();

        try {
            Locale::setDefault('de');
            self::assertSame('d. MMMM', $this->twig('de', "{{ date_pattern('MMMMd') }}"));
        } finally {
            Locale::setDefault($locale);
        }
    }

    private function render(string $locale): string
    {
        return $this->twig($locale, '<html {{ html_language() }}>{% apply mirror_for_rtl %}<p style="text-align: right">{% endapply %}');
    }

    private function twig(string $locale, string $template): string
    {
        $twig = new Environment(new ArrayLoader(['template' => $template]));
        $twig->addExtension(new LocaleExtension(new Translator($locale)));

        return $twig->render('template');
    }
}
