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

namespace SolidInvoice\DataGridBundle\Tests\Filter;

use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use SolidInvoice\DataGridBundle\Filter\SortFilter;
use SortDirection;

#[CoversClass(SortFilter::class)]
final class SortFilterTest extends TestCase
{
    private SortFilter $filter;

    private QueryBuilder & MockObject $queryBuilder;

    protected function setUp(): void
    {
        $this->queryBuilder = $this->createMock(QueryBuilder::class);
        $this->filter = new SortFilter('field');
    }

    public function testFilterAppliesCorrectOrderingWhenFieldIsSet(): void
    {
        $this->queryBuilder
            ->expects($this->once())
            ->method('orderBy')
            ->with('d.field', SortDirection::Ascending);

        $this->filter->filter($this->queryBuilder, null);
    }

    public function testFilterDoesNotApplyOrderingWhenFieldIsNotSet(): void
    {
        $sortFilter = new SortFilter('');

        $this->queryBuilder
            ->expects($this->never())
            ->method('orderBy');

        $sortFilter->filter($this->queryBuilder, null);
    }

    public function testFilterAppliesCorrectOrderingWhenDirectionIsDesc(): void
    {
        $sortFilter = new SortFilter('field', 'DESC');

        $this->queryBuilder
            ->expects($this->once())
            ->method('orderBy')
            ->with('d.field', SortDirection::Descending);

        $sortFilter->filter($this->queryBuilder, null);
    }

    public function testDirectionIsNeverAnythingButAscendingOrDescending(): void
    {
        $directions = [];
        $this->queryBuilder
            ->expects($this->exactly(3))
            ->method('orderBy')
            ->willReturnCallback(function (string $sort, SortDirection $direction) use (&$directions): QueryBuilder {
                $directions[] = $direction;

                return $this->queryBuilder;
            });

        new SortFilter('field', 'desc')->filter($this->queryBuilder, null);
        new SortFilter('field', 'asc')->filter($this->queryBuilder, null);
        new SortFilter('field', 'DESC, d.other')->filter($this->queryBuilder, null);

        self::assertSame([SortDirection::Descending, SortDirection::Ascending, SortDirection::Ascending], $directions);
    }
}
