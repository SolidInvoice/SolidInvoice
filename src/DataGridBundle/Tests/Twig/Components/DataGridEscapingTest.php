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

namespace SolidInvoice\DataGridBundle\Tests\Twig\Components;

use PHPUnit\Framework\Attributes\DataProvider;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\DataGridBundle\GridBuilder\Column\Column;
use SolidInvoice\DataGridBundle\GridBuilder\Column\CurrencyColumn;
use SolidInvoice\DataGridBundle\GridBuilder\Column\RelativeDateColumn;
use SolidInvoice\DataGridBundle\GridBuilder\Column\StatusColumn;
use SolidInvoice\DataGridBundle\GridBuilder\Column\StringColumn;
use SolidInvoice\DataGridBundle\GridBuilder\Column\UrlColumn;
use SolidInvoice\DataGridBundle\Render\GridFieldRenderer;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Whatever users store, a grid cell shows it as text.
 */
final class DataGridEscapingTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private const string PAYLOAD = '<img src=x onerror=alert(1)>';

    public function testAClientNameIsShownAsText(): void
    {
        ClientFactory::createOne(['company' => $this->company, 'name' => self::PAYLOAD, 'archived' => null]);
        ClientFactory::createOne(['company' => $this->company, 'name' => 'Smith &amp; Sons', 'archived' => null]);

        $cells = $this->cells('/clients/');

        self::assertStringContainsString(self::PAYLOAD, $cells->text());
        self::assertCount(0, $cells->filter('img[onerror]'));
        // The client form stores "&" encoded.
        self::assertStringContainsString('Smith & Sons', $cells->text());
    }

    public function testAMobileNumberIsShownAsText(): void
    {
        $cells = $this->cells('/users', self::PAYLOAD);

        self::assertStringContainsString(self::PAYLOAD, $cells->text());
        self::assertCount(0, $cells->filter('img[onerror]'));
        self::assertCount(1, $cells->filter('.datagrid-status'), 'Cells that are HTML on purpose still are');
    }

    /**
     * @return iterable<string, array{Column}>
     */
    public static function columns(): iterable
    {
        yield 'string' => [StringColumn::new('value')];
        yield 'formatted string' => [StringColumn::new('value')->formatValue(static fn (string $value): string => $value . '…')];
        yield 'translatable' => [StringColumn::new('value')->formatValue(static fn (string $value): TranslatableMessage => new TranslatableMessage('%name%', ['%name%' => $value]))];
        yield 'link' => [StringColumn::new('value')->linkTo('https://example.com')];
        yield 'status' => [StatusColumn::new('value')];
        yield 'relative date' => [RelativeDateColumn::new('value')];
        yield 'currency' => [CurrencyColumn::new('value')];
        yield 'url' => [UrlColumn::new('value')];
    }

    #[DataProvider('columns')]
    public function testNoColumnTypeRendersAValueAsHtml(Column $column): void
    {
        $entity = new class(self::PAYLOAD) {
            public function __construct(
                public string $value
            ) {
            }
        };

        $html = (string) self::getContainer()->get(GridFieldRenderer::class)->render($column, $entity);

        self::assertStringNotContainsStringIgnoringCase('<img', $html);
    }

    private function cells(string $path, ?string $mobile = null): Crawler
    {
        $user = UserFactory::createOne(['companies' => [$this->company], 'mobile' => $mobile]);

        self::ensureKernelShutdown();
        $browser = self::createClient();
        $browser->loginUser($user);

        $crawler = $browser->request(Request::METHOD_GET, $path);
        self::assertResponseIsSuccessful();

        return $crawler->filter('tbody');
    }
}
