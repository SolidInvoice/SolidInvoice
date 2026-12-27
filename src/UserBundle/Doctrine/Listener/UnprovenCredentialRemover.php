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
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;
use SolidInvoice\McpBundle\Entity\ConsentGrant;
use SolidInvoice\McpBundle\Entity\McpAccessToken;
use SolidInvoice\McpBundle\Entity\McpRefreshToken;
use SolidInvoice\McpBundle\Entity\OAuthAuthCode;
use SolidInvoice\NotificationBundle\Entity\TransportSetting;
use SolidInvoice\UserBundle\Entity\ApiToken;
use SolidInvoice\UserBundle\Entity\ApiTokenHistory;
use SolidInvoice\UserBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter;
use SolidWorx\Platform\PlatformBundle\Security\ResetPassword\ResetPasswordRequest;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * Clears what was set up on an account before its email address was proven.
 *
 * Someone else may have registered the address. When its owner takes the account over, with a password reset
 * or with Google, the address becomes verified and the password is replaced in one go. That is what this looks
 * for: verifying an address on its own keeps the password, so it is not a take-over.
 *
 * Two-factor authentication is left alone, because a reset link must not be a way around it.
 *
 * @see \SolidInvoice\UserBundle\Tests\Functional\ResetPasswordOfUnprovenAccountTest
 * @see \SolidInvoice\UserBundle\Tests\Functional\GoogleAccountLinkingTest
 */
#[AsEntityListener(Events::preUpdate, entity: User::class)]
final readonly class UnprovenCredentialRemover
{
    public function __invoke(User $user, PreUpdateEventArgs $event): void
    {
        if (! $event->hasChangedField('verified') || ! $user->isVerified() || ! $event->hasChangedField('password')) {
            return;
        }

        $this->deleteCredentials($user, $event->getObjectManager());

        $user->setGoogleId(null);
        $user->setMobile(null);
    }

    private function deleteCredentials(User $user, EntityManagerInterface $entityManager): void
    {
        // These belong to a company, and all of the user's companies count here.
        $filters = $entityManager->getFilters();
        $filtered = $filters->isEnabled(TenantFilter::NAME);

        if ($filtered) {
            $filters->suspend(TenantFilter::NAME);
        }

        try {
            foreach ([
                'DELETE FROM ' . ApiTokenHistory::class . ' h WHERE h.token IN (SELECT a.id FROM ' . ApiToken::class . ' a WHERE a.user = :user)',
                'DELETE FROM ' . ApiToken::class . ' a WHERE a.user = :user',
                'DELETE FROM ' . McpRefreshToken::class . ' r WHERE r.accessToken IN (SELECT t.id FROM ' . McpAccessToken::class . ' t WHERE t.user = :user)',
                'DELETE FROM ' . McpAccessToken::class . ' t WHERE t.user = :user',
                'DELETE FROM ' . OAuthAuthCode::class . ' c WHERE c.user = :user',
                'DELETE FROM ' . ConsentGrant::class . ' g WHERE g.user = :user',
                'DELETE FROM ' . TransportSetting::class . ' n WHERE n.user = :user',
                'DELETE FROM ' . ResetPasswordRequest::class . ' p WHERE p.user = :user',
            ] as $dql) {
                $entityManager->createQuery($dql)
                    ->setParameter('user', $user->getId(), UlidType::NAME)
                    ->execute();
            }
        } finally {
            if ($filtered) {
                $filters->restore(TenantFilter::NAME);
            }
        }
    }
}
