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

namespace SolidInvoice\McpBundle\OAuth;

use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\UserBundle\Entity\User;

/**
 * Holds the user and company an auth code or access token is being issued for, so the
 * repositories can bind it to the correct tenant.
 *
 * Set by the Authorize action from the consent step, and by the token grants from the auth
 * code or refresh token being exchanged. Whoever sets it clears it again.
 */
final class PendingAuthorization
{
    private ?User $user = null;

    private ?Company $company = null;

    public function set(User $user, Company $company): void
    {
        $this->user = $user;
        $this->company = $company;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function getCompany(): ?Company
    {
        return $this->company;
    }

    public function clear(): void
    {
        $this->user = null;
        $this->company = null;
    }
}
