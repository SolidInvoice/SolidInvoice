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

namespace SolidInvoice\CoreBundle\Tests\Translation;

use MessageFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Throwable;
use function array_diff;
use function array_fill_keys;
use function array_intersect_key;
use function array_unique;
use function basename;
use function explode;
use function preg_match_all;
use function range;
use function sort;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function substr_count;
use function trim;

/**
 * What can break a page in one language only: a lost placeholder, an empty text, a missing plural form.
 *
 * A text that is not translated yet is no error, since it shows in English until the translators get to it.
 */
final class LanguageCatalogTest extends TestCase
{
    private const string DIRECTORY = __DIR__ . '/../../../../translations';

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function catalogs(): iterable
    {
        foreach (new Finder()->files()->in(self::DIRECTORY)->name('*.yml')->notName('*.en.yml') as $file) {
            [$domain, $locale] = explode('.', $file->getFilename());

            // Texts a dependency lacks in this language have no English file here.
            if (is_file(self::DIRECTORY . '/' . $domain . '.en.yml')) {
                yield $file->getFilename() => [$file->getPathname(), $domain, $locale];
            }
        }
    }

    #[DataProvider('catalogs')]
    public function testEveryTextWorksInThisLanguage(string $path, string $domain, string $locale): void
    {
        $english = $this->load(self::DIRECTORY . '/' . $domain . '.en.yml', 'en', $domain);
        $errors = [];

        foreach (array_intersect_key($this->load($path, $locale, $domain), $english) as $key => $text) {
            if (trim($text) === '' && trim($english[$key]) !== '') {
                $errors[] = sprintf('%s is empty', $key);
            } elseif (str_ends_with($domain, '+intl-icu')) {
                $errors = [...$errors, ...$this->icuErrors($key, $english[$key], $text, $locale)];
            } else {
                if ($this->placeholders($english[$key]) !== $this->placeholders($text)) {
                    $errors[] = sprintf('%s: expected the placeholders of "%s", got "%s"', $key, $english[$key], $text);
                }

                $errors = [...$errors, ...$this->pluralErrors($key, $text, $locale)];
            }
        }

        self::assertSame([], $errors, basename($path));
    }

    /**
     * @return array<string, string>
     */
    private function load(string $path, string $locale, string $domain): array
    {
        return new YamlFileLoader()->load($path, $locale, $domain)->all($domain);
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/%\w+%|\{\{ ?\w+ ?\}\}|\{[a-z]\w*\}/', $text, $matches);
        $names = array_unique($matches[0]);
        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    private function icuErrors(string $key, string $english, string $text, string $locale): array
    {
        $errors = [];
        $arguments = static function (string $message): array {
            // `other {selected}` is a branch with one word in it, not the argument {selected}.
            preg_match_all('/(?<!zero |one |two |few |many |other )\{\s*(\w+)\s*(?:\}|,\s*(?:plural|select|selectordinal|number|date)\b)/', $message, $matches);
            return array_unique($matches[1]);
        };
        $expected = $arguments($english);

        foreach (array_diff($expected, $arguments($text)) as $name) {
            $errors[] = sprintf('%s lacks {%s}', $key, $name);
        }

        foreach ($this->pluralForms($locale) as $form => $covered) {
            preg_match_all('/(?:' . $covered . ')\s*\{/', $text, $matches);

            if (count($matches[0]) < substr_count($text, ', plural,')) {
                $errors[] = sprintf('%s lacks the plural form "%s"', $key, $form);
            }
        }

        foreach ([...range(0, 30), 100, 101, 1000] as $count) {
            try {
                $result = new MessageFormatter($locale, $text)->format(array_fill_keys($expected, $count));
            } catch (Throwable $e) {
                $result = $e->getMessage();
                $errors[] = sprintf('%s does not format: %s', $key, $result);

                break;
            }

            if ($result === false || trim($result) === '' && trim($text) !== '' && ! str_contains($text, '=0')) {
                $errors[] = sprintf('%s is empty for %d', $key, $count);

                break;
            }
        }

        return $errors;
    }

    /**
     * The plural forms the language uses for whole numbers, each with the pattern of what provides it.
     *
     * @return array<string, string>
     */
    private function pluralForms(string $locale): array
    {
        $forms = ['other' => '\bother'];
        $formatter = new MessageFormatter($locale, '{n, plural, zero {zero} one {one} two {two} few {few} many {many} other {other}}');

        foreach (range(0, 200) as $count) {
            $form = (string) $formatter->format(['n' => $count]);
            $forms[$form] = match ($form) {
                'zero' => '\bzero|=0',
                'one' => '\bone|=1',
                'two' => '\btwo|=2',
                default => '\b' . $form,
            };
        }

        return $forms;
    }

    /**
     * @return list<string>
     */
    private function pluralErrors(string $key, string $text, string $locale): array
    {
        if (! str_contains($text, '|')) {
            return [];
        }

        foreach (range(1, 100) as $count) {
            try {
                new IdentityTranslator()->trans($text, ['%count%' => $count], null, $locale);
            } catch (Throwable $e) {
                return [sprintf('%s: %s', $key, $e->getMessage())];
            }
        }

        return [];
    }
}
