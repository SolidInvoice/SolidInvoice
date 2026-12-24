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

namespace SolidInvoice\UserBundle\Security\Voter;

use Override;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermission;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * SolidInvoice has no roles yet, so nobody may change, remove or promote another member. The platform's
 * routes for that exist regardless, and its own voter would let every member use them. These permissions
 * are decided unanimously (platform.yaml), so this refusal wins.
 *
 * @extends Voter<string, mixed>
 */
final class MemberPermissionVoter extends Voter
{
    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [TenantPermission::MEMBERS_MANAGE, TenantPermission::OWNERSHIP_TRANSFER], true);
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return false;
    }
}
