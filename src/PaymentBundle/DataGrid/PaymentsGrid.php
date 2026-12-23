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

namespace SolidInvoice\PaymentBundle\DataGrid;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityNotFoundException;
use Override;
use SolidInvoice\DataGridBundle\Attributes\AsDataGrid;
use SolidInvoice\DataGridBundle\Grid;
use SolidInvoice\DataGridBundle\GridBuilder\Action\Action;
use SolidInvoice\DataGridBundle\GridBuilder\Action\ViewAction;
use SolidInvoice\DataGridBundle\GridBuilder\Column\Column;
use SolidInvoice\DataGridBundle\GridBuilder\Column\DateTimeColumn;
use SolidInvoice\DataGridBundle\GridBuilder\Column\MoneyColumn;
use SolidInvoice\DataGridBundle\GridBuilder\Column\StringColumn;
use SolidInvoice\DataGridBundle\GridBuilder\Filter\ChoiceFilter;
use SolidInvoice\DataGridBundle\GridBuilder\Filter\DateRangeFilter;
use SolidInvoice\DataGridBundle\GridBuilder\Filter\EntityFilter;
use SolidInvoice\DataGridBundle\GridBuilder\Query;
use SolidInvoice\DataGridBundle\Source\ORMSource;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\PaymentBundle\Entity\Payment;
use SolidInvoice\PaymentBundle\Entity\PaymentMethod;
use SolidInvoice\PaymentBundle\Enum\PaymentStatus;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Translation\TranslatableMessage;
use function array_key_exists;

/**
 * @see \SolidInvoice\PaymentBundle\Tests\DataGrid\PaymentsGridTest
 */
#[AsDataGrid(name: 'payments_grid', title: 'Payments')]
final class PaymentsGrid extends Grid
{
    public function entityFQCN(): string
    {
        return Payment::class;
    }

    /**
     * @return Column[]
     */
    #[Override]
    public function columns(): array
    {
        return [
            StringColumn::new('invoice')
                ->label('payment.list.grid.invoice_number')
                ->searchable(false)
                ->formatValue(static function (Invoice $invoice) {
                    try {
                        return $invoice->getInvoiceId();
                    } catch (EntityNotFoundException) {
                        return null;
                    }
                })
                ->linkToRoute('_invoices_view', ['id' => 'invoice.id']),
            StringColumn::new('client')
                ->label('label.client')
                ->searchable(false)
                ->linkToRoute('_clients_view', ['id' => 'client.id']),
            StringColumn::new('method')
                ->label('payment.list.grid.method')
                ->searchable(false)
                ->linkToRoute('_payment_settings_index', ['method' => 'method.gatewayName'])
                ->filter(
                    EntityFilter::new(PaymentMethod::class, 'method', 'name')
                        ->multiple()
                ),
            StringColumn::new('status')
                ->label('label.status')
                ->twigFunction('payment_label')
                ->filter(ChoiceFilter::new('status', array_column(array_map(static fn (PaymentStatus $s) => [$s->value, $s->getLabel()], PaymentStatus::cases()), 1, 0))->multiple()),
            DateTimeColumn::new('completed')
                ->label('payment.list.grid.completed_date')
                ->format('d F Y')
                ->filter(new DateRangeFilter('completed')),
            StringColumn::new('message')
                ->label('payment.list.grid.message'),
            MoneyColumn::new('amount')
                ->label('payment.list.grid.amount')
                ->searchable(false)
                ->sortableField('totalAmount'),
            DateTimeColumn::new('created')
                ->inUserTimezone()
                ->label('label.created')
                ->format('d F Y')
                ->filter(new DateRangeFilter('created')),
        ];
    }

    /**
     * @return list<Action>
     */
    #[Override]
    public function actions(): array
    {
        return [
            ViewAction::new('_invoices_payment_view', ['id' => 'id']),
            // Only a captured payment has a receipt; the others answer with a 404.
            Action::new('_invoices_receipt_view', ['id' => 'id'])
                ->label('payment.receipt.action.view')
                ->icon('file-type-pdf')
                ->inMenu(),
            Action::new('_invoices_receipt_download', ['id' => 'id'])
                ->label('payment.receipt.action.download')
                ->icon('download')
                ->inMenu(),
        ];
    }

    #[Override]
    public function query(EntityManagerInterface $entityManager, Query $query): Query
    {
        $query = parent::query($entityManager, $query);

        if (array_key_exists('client_id', $this->context) && null !== $this->context['client_id']) {
            $query
                ->getQueryBuilder()
                ->where(ORMSource::ALIAS . '.client = :client_id')
                ->setParameter('client_id', $this->context['client_id'], UlidType::NAME);
        }

        if (array_key_exists('invoice_id', $this->context) && null !== $this->context['invoice_id']) {
            $query
                ->getQueryBuilder()
                ->where(ORMSource::ALIAS . '.invoice = :invoice_id')
                ->setParameter('invoice_id', $this->context['invoice_id'], UlidType::NAME);
        }

        return $query;
    }

    // Payments are not created directly - they arrive when a client pays an
    // invoice. So the first-run CTA points at invoice creation (the actual next
    // step) rather than leaving the empty state a dead end with no action.
    public function getCreateRoute(): string
    {
        return '_invoices_create';
    }

    #[Override]
    public function getCreateLabel(): TranslatableMessage
    {
        return new TranslatableMessage('datagrid.empty.payment.create');
    }

    #[Override]
    public function getEmptyTitle(): TranslatableMessage
    {
        return new TranslatableMessage('datagrid.empty.payment.title');
    }

    #[Override]
    public function getEmptyDescription(): TranslatableMessage
    {
        return new TranslatableMessage('datagrid.empty.payment.description');
    }
}
