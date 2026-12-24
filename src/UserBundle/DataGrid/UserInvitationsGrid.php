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

namespace SolidInvoice\UserBundle\DataGrid;

use Override;
use SolidInvoice\DataGridBundle\Attributes\AsDataGrid;
use SolidInvoice\DataGridBundle\Grid;
use SolidInvoice\DataGridBundle\GridBuilder\Action\Action;
use SolidInvoice\DataGridBundle\GridBuilder\Batch\BatchAction;
use SolidInvoice\DataGridBundle\GridBuilder\Column\Column;
use SolidInvoice\DataGridBundle\GridBuilder\Column\RelativeDateColumn;
use SolidInvoice\DataGridBundle\GridBuilder\Column\StatusColumn;
use SolidInvoice\DataGridBundle\GridBuilder\Column\StringColumn;
use SolidInvoice\UserBundle\Entity\UserInvitation;
use SolidInvoice\UserBundle\Enum\InvitationStatus;
use SolidInvoice\UserBundle\Repository\UserInvitationRepository;

#[AsDataGrid(name: 'user_invitations', title: 'User Invitations')]
final class UserInvitationsGrid extends Grid
{
    public function entityFQCN(): string
    {
        return UserInvitation::class;
    }

    /**
     * @return Column[]
     */
    #[Override]
    public function columns(): array
    {
        return [
            StringColumn::new('email')
                ->label('label.email_address'),
            RelativeDateColumn::new('created')
                ->inUserTimezone()
                ->label('users.grid.invitation.invited'),
            RelativeDateColumn::new('expiresAt')
                ->inUserTimezone()
                ->label('users.grid.invitation.expires'),
            StatusColumn::new('status')
                ->label('label.status')
                ->statusMap([
                    InvitationStatus::Pending->value => 'warning',
                    InvitationStatus::Expired->value => 'danger',
                ])
                ->formatValue(static fn (mixed $value, UserInvitation $invitation): string => $invitation->isExpired()
                    ? InvitationStatus::Expired->value
                    : $invitation->getStatus()->value),
            StringColumn::new('invitedBy.email')
                ->label('users.grid.invitation.invited_by'),
        ];
    }

    /**
     * @return Action[]
     */
    #[Override]
    public function actions(): array
    {
        return [
            Action::new('_user_resend_invite', ['id' => 'id'])
                ->label('users.grid.invitation.actions.resend')
                ->icon('mail'),
            Action::new('_user_delete_invite', ['id' => 'id'])
                ->label('action.delete')
                ->icon('trash')
                ->color('danger')
                ->confirm('users.grid.invitation.delete_confirm'),
        ];
    }

    #[Override]
    public function batchActions(): iterable
    {
        yield BatchAction::new('action.delete')
            ->icon('trash')
            ->color('danger')
            ->confirm()
            ->confirmMessage('users.grid.invitation.batch_delete_confirm')
            ->action(static function (UserInvitationRepository $repository, array $selectedItems): void {
                $repository->deleteInvitations($selectedItems);
            });
    }
}
