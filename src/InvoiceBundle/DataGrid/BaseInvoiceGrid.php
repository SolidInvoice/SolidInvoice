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

namespace SolidInvoice\InvoiceBundle\DataGrid;

use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use Doctrine\ORM\EntityManagerInterface;
use Money\Money;
use Override;
use SolidInvoice\CoreBundle\Doctrine\Filter\ArchivableFilter;
use SolidInvoice\DataGridBundle\Grid;
use SolidInvoice\DataGridBundle\GridBuilder\Action\Action;
use SolidInvoice\DataGridBundle\GridBuilder\Action\EditAction;
use SolidInvoice\DataGridBundle\GridBuilder\Action\ViewAction;
use SolidInvoice\DataGridBundle\GridBuilder\Batch\BatchAction;
use SolidInvoice\DataGridBundle\GridBuilder\Column\Column;
use SolidInvoice\DataGridBundle\GridBuilder\Column\MoneyColumn;
use SolidInvoice\DataGridBundle\GridBuilder\Column\RelativeDateColumn;
use SolidInvoice\DataGridBundle\GridBuilder\Column\StringColumn;
use SolidInvoice\DataGridBundle\GridBuilder\Filter\ChoiceFilter;
use SolidInvoice\DataGridBundle\GridBuilder\Filter\DateRangeFilter;
use SolidInvoice\DataGridBundle\GridBuilder\Query;
use SolidInvoice\DataGridBundle\Source\ORMSource;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\InvoiceBundle\Enum\InvoiceStatus;
use SolidInvoice\InvoiceBundle\Repository\InvoiceRepository;
use SolidInvoice\MoneyBundle\Calculator;
use SortDirection;

abstract class BaseInvoiceGrid extends Grid
{
    public function __construct(
        protected readonly Calculator $calculator,
    ) {
    }

    public function entityFQCN(): string
    {
        return Invoice::class;
    }

    /**
     * @return Column[]
     */
    #[Override]
    public function columns(): array
    {
        return [
            StringColumn::new('invoiceId')
                ->label('invoice.grid.invoice_number'),
            RelativeDateColumn::new('invoiceDate')
                ->label('invoice.date')
                ->format('d F Y')
                ->filter(new DateRangeFilter('invoiceDate')),
            StringColumn::new('client')
                ->label('label.client')
                ->searchable(false)
                ->linkToRoute('_clients_view', ['id' => 'client.id']),
            MoneyColumn::new('balance')
                ->label('invoice.grid.balance')
                ->formatValue(fn (BigNumber $value, Invoice $invoice) => new Money((string) $value, $invoice->getCurrency())),
            RelativeDateColumn::new('due')
                ->label('billing.due_date')
                ->format('d F Y')
                ->filter(new DateRangeFilter('due')),
            RelativeDateColumn::new('paidDate')
                ->label('invoice.paid_date')
                ->format('d F Y')
                ->filter(new DateRangeFilter('paidDate')),
            StringColumn::new('status')
                ->label('label.status')
                ->twigFunction('invoice_label')
                ->filter(ChoiceFilter::new('status', array_column(array_map(static fn (InvoiceStatus $s) => [$s->value, $s->getLabel()], InvoiceStatus::cases()), 1, 0))->multiple()),
            MoneyColumn::new('total')
                ->label('billing.total')
                ->formatValue(fn (BigNumber $value, Invoice $invoice) => new Money((string) $value, $invoice->getCurrency())),
            MoneyColumn::new('tax')
                ->label('billing.tax')
                ->formatValue(fn (BigNumber $value, Invoice $invoice) => new Money((string) $value, $invoice->getCurrency())),
            MoneyColumn::new('payableAmount')
                ->label('invoice.grid.payable')
                ->searchable(false)
                ->formatValue(function (BigNumber $value, Invoice $invoice): Money {
                    // Render the explicit payable figure only when withholding is in
                    // play; otherwise mirror the grand total so the column stays
                    // meaningful for invoices without TDS-style deductions.
                    $withholding = $invoice->getWithholdingAmount();
                    $amount = $withholding->isPositive() ? $value : $invoice->getTotal();

                    return new Money((string) $amount, $invoice->getCurrency());
                }),
            MoneyColumn::new('discount.value')
                ->label('billing.discount')
                ->searchable(false)
                ->formatValue(function (float | BigNumber $value, Invoice $invoice): Money {
                    $discountAmount = $this->calculator->calculateDiscount($invoice);

                    return new Money((string) $discountAmount->toScale(0, RoundingMode::HalfUp), $invoice->getCurrency());
                }),
        ];
    }

    /**
     * @return Action[]
     */
    #[Override]
    public function actions(): array
    {
        return [
            ViewAction::new('_invoices_view', ['id' => 'id']),
            EditAction::new('_invoices_edit', ['id' => 'id']),
        ];
    }

    #[Override]
    public function batchActions(): iterable
    {
        yield BatchAction::new('action.delete')
            ->icon('trash')
            ->color('danger')
            ->action(static function (InvoiceRepository $repository, array $selectedItems): void {
                $repository->deleteInvoices($selectedItems);
            });
    }

    /**
     * Joins the client eagerly so the money columns above and the client
     * column never touch a lazy reference: without this, an archived
     * client throws EntityNotFoundException the moment a row renders,
     * whether or not the invoice itself is also archived. A left join is
     * safe here because Invoice::$client is `nullable: false` — it never
     * actually surfaces a null row.
     */
    #[Override]
    public function query(EntityManagerInterface $entityManager, Query $query): Query
    {
        $query->getQueryBuilder()
            ->select(ORMSource::ALIAS, 'client')
            ->leftJoin(ORMSource::ALIAS . '.client', 'client')
            ->orderBy(ORMSource::ALIAS . '.invoiceDate', SortDirection::Descending);

        return ArchivableFilter::suspendForJoinedAssociations($entityManager, $query);
    }
}
