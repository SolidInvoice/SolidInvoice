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

namespace SolidInvoice\CoreBundle\Tests\Templates;

use Money\Currency;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use SolidInvoice\CoreBundle\Entity\BillingTemplate;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Repository\BillingTemplateRepository;
use SolidInvoice\CoreBundle\Templates\BillingDocumentType;
use SolidInvoice\CoreBundle\Templates\BillingTemplateChannel;
use SolidInvoice\CoreBundle\Templates\BillingTemplateRenderer;
use SolidInvoice\CoreBundle\Templates\PreviewInvoiceFactory;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\MoneyBundle\Calculator;
use SolidInvoice\MoneyBundle\Formatter\MoneyFormatter;
use SolidInvoice\SettingsBundle\SystemConfig;
use Symfony\Component\Translation\IdentityTranslator;
use Twig\Error\Error;
use function str_repeat;

final class BillingTemplateRendererTest extends TestCase
{
    private BillingTemplateRenderer $renderer;

    private Invoice $invoice;

    #[Override]
    protected function setUp(): void
    {
        $config = $this->createStub(SystemConfig::class);
        $config->method('getCurrency')->willReturn(new Currency('EUR'));
        $this->invoice = new PreviewInvoiceFactory($config)->create();
        $this->invoice->setCompany(new Company('Studio'));
        $this->invoice->setCurrencyCode('USD');
        $this->invoice->setNotes('Private note');

        $templates = $this->createStub(BillingTemplateRepository::class);
        $templates->method('findActive')->willReturn(new BillingTemplate(
            BillingDocumentType::Invoice,
            BillingTemplateChannel::View,
            'Broken',
            '{{ invoice.unknown }}',
        ));
        $this->renderer = new BillingTemplateRenderer($templates, new MoneyFormatter('en_US', $config), new IdentityTranslator(), new NullLogger(), $config, new Calculator());
    }

    public function testAllowsBasicFormattingWithoutRemoteResourcesOrPositioning(): void
    {
        $html = $this->renderer->render(
            '<p style="color: #123456; position: fixed; background-color: url(remote); padding: 6px">Example</p>',
            $this->invoice,
        );

        self::assertSame('<p style="color: #123456; padding: 6px">Example</p>', (string) $html);
    }

    public function testEscapesFieldsAndSanitizesTheResultUsingTheIssuedCurrency(): void
    {
        $this->invoice->getClient()?->setName('<b>Client & Co</b>');
        $html = (string) $this->renderer->render(<<<'TWIG'
            <script>unsafe()</script><img src="https://example.com/tracker">
            <p onclick="unsafe()" style="background:url(remote)">{{ invoice.client.name }}</p>
            <a href="javascript:unsafe()">Link</a>
            <strong>{{ invoice.total }}</strong>
            TWIG
            , $this->invoice);

        self::assertStringContainsString('<p>&lt;b&gt;Client &amp; Co&lt;/b&gt;</p>', $html);
        self::assertStringContainsString('<strong>$2,500.00</strong>', $html);
        self::assertStringNotContainsString('unsafe', $html);
        self::assertStringNotContainsString('tracker', $html);
        self::assertStringNotContainsString('remote', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rejectedTemplates(): iterable
    {
        yield 'invalid syntax' => ['{% if %}'];
        yield 'internal notes' => ['{{ invoice.notes }}'];
        yield 'company secrets' => ['{{ company.settings }}'];
        yield 'application globals' => ['{{ app.user }}'];
        yield 'file helper' => ['{{ file("anything") }}'];
        yield 'include' => ['{% include "other" %}'];
        yield 'inheritance' => ['{% extends "other" %}'];
        yield 'escaping disabled' => ['{% autoescape false %}{{ invoice.terms }}{% endautoescape %}'];
        yield 'raw fields' => ['{{ invoice.client.name|raw }}'];
        yield 'range' => ['{% for i in 1..10 %}{{ i }}{% endfor %}'];
        yield 'nested loops' => ['{% for row in invoice.lines %}{% for item in invoice.lines %}x{% endfor %}{% endfor %}'];
        yield 'regular expressions' => ['{{ invoice.client.name matches "/abc/" }}'];
        yield 'no visible content' => ['<script>unsafe()</script>'];
        yield 'source limit' => [str_repeat('a', BillingTemplateRenderer::MAX_SOURCE_BYTES + 1)];
    }

    #[DataProvider('rejectedTemplates')]
    public function testRejectsInvalidOrUnsafeTemplates(string $source): void
    {
        $this->expectException(Error::class);
        $this->renderer->render($source, $this->invoice);
    }

    public function testAnErrorInAnActiveTemplateAllowsTheDesignToTakeOver(): void
    {
        self::assertNull($this->renderer->renderActive($this->invoice, BillingTemplateChannel::View));
    }
}
