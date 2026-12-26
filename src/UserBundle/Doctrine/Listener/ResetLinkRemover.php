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

namespace SolidInvoice\UserBundle\Doctrine\Listener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;
use SolidInvoice\UserBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Security\ResetPassword\ResetPasswordRequest;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * Removes a user's open password reset links when their email address changes.
 *
 * Opening a reset link verifies the account's current address, but it only proves who reads mail at the
 * address it was sent to.
 *
 * @see \SolidInvoice\UserBundle\Tests\Functional\ResetLinkAfterEmailChangeTest
 */
#[AsEntityListener(Events::preUpdate, entity: User::class)]
final readonly class ResetLinkRemover
{
    public function __invoke(User $user, PreUpdateEventArgs $event): void
    {
        if (! $event->hasChangedField('email')) {
            return;
        }

        $event->getObjectManager()
            ->createQuery('DELETE FROM ' . ResetPasswordRequest::class . ' r WHERE r.user = :user')
            ->setParameter('user', $user->getId(), UlidType::NAME)
            ->execute();
    }
}
