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
use SolidInvoice\DataGridBundle\GridBuilder\Column\Column;
use SolidInvoice\DataGridBundle\GridBuilder\Column\RelativeDateColumn;
use SolidInvoice\DataGridBundle\GridBuilder\Column\StatusColumn;
use SolidInvoice\DataGridBundle\GridBuilder\Column\StringColumn;
use SolidInvoice\UserBundle\Entity\User;
use Symfony\Component\Translation\TranslatableMessage;

#[AsDataGrid(name: 'users_list', title: 'Users')]
final class UserGrid extends Grid
{
    public function entityFQCN(): string
    {
        return User::class;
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
            StringColumn::new('mobile')
                ->label('profile.show.mobile')
                ->formatValue(fn ($value) => $value ?: '—'),
            RelativeDateColumn::new('created')
                ->inUserTimezone()
                ->label('users.grid.joined'),
            RelativeDateColumn::new('lastLogin')
                ->inUserTimezone()
                ->label('profile.show.last_login')
                ->formatValue(static fn ($value) => $value ?: new TranslatableMessage('users.grid.never_logged_in')),
            StatusColumn::new('enabled')
                ->label('label.status')
                ->formatValue(fn ($value) => $value ? 'active' : 'disabled')
                ->statusMap([
                    'active' => 'success',
                    'disabled' => 'danger',
                ]),
        ];
    }
}
