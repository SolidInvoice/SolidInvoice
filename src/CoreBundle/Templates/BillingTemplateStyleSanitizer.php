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

namespace SolidInvoice\CoreBundle\Templates;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;
use function explode;
use function implode;
use function preg_match;
use function trim;

/** Only simple presentation values shared by browser, email and PDF. No URLs, functions or positioning. */
final class BillingTemplateStyleSanitizer implements AttributeSanitizerInterface
{
    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $safe = [];
        foreach (explode(';', $value) as $declaration) {
            [$property, $setting] = explode(':', $declaration, 2) + [1 => ''];
            $property = trim($property);
            $setting = trim($setting);
            $allowed = match ($property) {
                'color', 'background-color' => '/^(?:#[a-f0-9]{3}|#[a-f0-9]{6}|[a-z]{3,20})$/iD',
                'text-align' => '/^(left|center|right|justify)$/D',
                'font-weight' => '/^(normal|bold|[1-9]00)$/D',
                'font-size', 'padding' => '/^(?:0|[0-9]{1,2}(?:px|pt))$/D',
                'width' => '/^(?:[1-9][0-9]?|100)%$/D',
                default => null,
            };
            if (null !== $allowed && preg_match($allowed, $setting)) {
                $safe[] = $property . ': ' . $setting;
            }
        }

        return [] === $safe ? null : implode('; ', $safe);
    }
}
