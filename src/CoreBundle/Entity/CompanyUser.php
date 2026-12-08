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

namespace SolidInvoice\CoreBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Model\UserTenant;

/**
 * A user's membership of a company: the platform's tenant membership, kept in `user_company`.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE_NAME)]
#[ORM\UniqueConstraint(name: 'uniq_user_company', columns: ['user_id', 'company_id'])]
#[ORM\AssociationOverrides([
    new ORM\AssociationOverride(name: 'user', inversedBy: 'memberships'),
    new ORM\AssociationOverride(
        name: 'tenant',
        joinColumns: [new ORM\JoinColumn(name: 'company_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')],
        inversedBy: 'memberships',
    ),
])]
class CompanyUser extends UserTenant
{
    final public const string TABLE_NAME = 'user_company';
}
