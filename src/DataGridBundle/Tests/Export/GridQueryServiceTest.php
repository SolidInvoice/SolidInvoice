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

namespace SolidInvoice\DataGridBundle\Tests\Export;

use PHPUnit\Framework\Attributes\DataProvider;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\DataGridBundle\Export\GridQueryService;
use SolidInvoice\DataGridBundle\GridInterface;
use SolidInvoice\DataGridBundle\Source\SourceInterface;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\InvoiceBundle\DataGrid\InvoiceGrid;
use SolidInvoice\UserBundle\DataGrid\UserGrid;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The sort value comes from the browser: only columns the grid offers for sorting reach the query.
 */
final class GridQueryServiceTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    /**
     * @return iterable<string, array{class-string<GridInterface>, string}>
     */
    public static function rejectedSorts(): iterable
    {
        yield 'expression with a subquery' => [InvoiceGrid::class, 'total * CASE WHEN (SELECT COUNT(c) FROM SolidInvoice\CoreBundle\Entity\Company c) > 0 THEN 1 ELSE -1 END'];
        yield 'expression in the direction' => [InvoiceGrid::class, "total,ASC, CASE WHEN (SELECT COUNT(u.id) FROM SolidInvoice\UserBundle\Entity\User u WHERE u.password LIKE 'x%') > 0 THEN d.total ELSE d.tax END"];
        yield 'arithmetic' => [InvoiceGrid::class, 'id+1'];
        yield 'field that is not a column' => [UserGrid::class, 'password'];
        yield 'field of a relation' => [UserGrid::class, 'apiTokens.token,desc'];
        yield 'unknown field' => [InvoiceGrid::class, 'nope'];
    }

    /**
     * @param class-string<GridInterface> $grid
     */
    #[DataProvider('rejectedSorts')]
    public function testASortThatIsNotASortableColumnNeverReachesTheQuery(string $grid, string $sort): void
    {
        $dql = $this->dql($grid, $sort);

        foreach (['SELECT COUNT', 'CASE', '+1', 'password', 'apiTokens', 'nope'] as $fragment) {
            self::assertStringNotContainsString($fragment, $dql);
        }
    }

    public function testSortableColumnsAreApplied(): void
    {
        self::assertStringEndsWith('ORDER BY d.total DESC', $this->dql(InvoiceGrid::class, 'total,desc'));
        self::assertStringEndsWith('ORDER BY d.total ASC', $this->dql(InvoiceGrid::class, 'total,asc'));
        self::assertStringEndsWith('ORDER BY d.total ASC', $this->dql(InvoiceGrid::class, 'total'));
        self::assertStringEndsWith('ORDER BY d.invoiceDate DESC', $this->dql(InvoiceGrid::class, ''));
    }

    public function testThePageRendersInItsOwnOrderForAnUnknownSort(): void
    {
        $user = UserFactory::createOne(['companies' => [$this->company]]);
        ClientFactory::createOne(['company' => $this->company, 'name' => 'Some client', 'archived' => null]);

        self::ensureKernelShutdown();
        $browser = self::createClient();
        $browser->loginUser($user);
        $browser->request(Request::METHOD_GET, '/clients/', ['sort' => 'id) nope']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('tbody', 'Some client');
    }

    /**
     * @param class-string<GridInterface> $gridClass
     */
    private function dql(string $gridClass, string $sort): string
    {
        $grid = self::getContainer()->get($gridClass);
        $grid->initialize([]);

        $builder = self::getContainer()->get(SourceInterface::class)->fetch($grid)->getQueryBuilder();
        self::getContainer()->get(GridQueryService::class)->applyFilters($grid, $builder, $sort, '', []);

        // Also proves that the query is valid.
        self::assertNotEmpty($builder->getQuery()->getSQL());

        return $builder->getDQL();
    }
}
