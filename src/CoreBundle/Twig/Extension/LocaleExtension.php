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

namespace SolidInvoice\CoreBundle\Twig\Extension;

use Override;
use SolidInvoice\CoreBundle\Util\LocalizedDate;
use SolidInvoice\CoreBundle\Util\TextDirection;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;
use function htmlspecialchars;
use function mb_strtoupper;
use function sprintf;
use function str_replace;
use function str_starts_with;
use function transliterator_transliterate;

/**
 * @see \SolidInvoice\CoreBundle\Tests\Twig\Extension\LocaleExtensionTest
 */
final class LocaleExtension extends AbstractExtension
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @return list<TwigFunction>
     */
    #[Override]
    public function getFunctions(): array
    {
        return [
            // The ICU pattern for some date fields, in the order the current language writes them.
            new TwigFunction('date_pattern', LocalizedDate::pattern(...)),
            // The lang and dir attributes for the <html> tag of a PDF or an email.
            new TwigFunction('html_language', $this->htmlLanguage(...), ['is_safe' => ['html']]),
        ];
    }

    /**
     * @return list<TwigFilter>
     */
    #[Override]
    public function getFilters(): array
    {
        return [
            // Twig's own `upper` turns the Turkish i into I instead of İ.
            new TwigFilter('upper_text', $this->upper(...)),
            // Swaps the inline left and right styles of an email or a document preview in Arabic.
            new TwigFilter('mirror_for_rtl', $this->mirror(...), ['is_safe' => ['html']]),
        ];
    }

    private function upper(string $text): string
    {
        return str_starts_with($this->translator->getLocale(), 'tr')
            ? (string) transliterator_transliterate('tr-Upper', $text)
            : mb_strtoupper($text);
    }

    private function mirror(string $html): string
    {
        return TextDirection::of($this->translator->getLocale()) === 'rtl' ? TextDirection::mirror($html) : $html;
    }

    private function htmlLanguage(): string
    {
        $locale = str_replace('_', '-', $this->translator->getLocale());

        return sprintf('lang="%s" dir="%s"', htmlspecialchars($locale), TextDirection::of($locale));
    }
}
