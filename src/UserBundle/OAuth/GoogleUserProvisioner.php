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

namespace SolidInvoice\UserBundle\OAuth;

use Doctrine\ORM\EntityManagerInterface;
use SolidInvoice\McpBundle\Entity\ConsentGrant;
use SolidInvoice\McpBundle\Entity\McpAccessToken;
use SolidInvoice\McpBundle\Entity\McpRefreshToken;
use SolidInvoice\McpBundle\Entity\OAuthAuthCode;
use SolidInvoice\NotificationBundle\Entity\TransportSetting;
use SolidInvoice\UserBundle\Entity\ApiToken;
use SolidInvoice\UserBundle\Entity\ApiTokenHistory;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Enum\SignupMethod;
use SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter;
use SolidWorx\Platform\PlatformBundle\Security\ResetPassword\ResetPasswordRequest;
use SolidWorx\Toggler\ToggleInterface;
use Symfony\Bridge\Doctrine\Types\UlidType;
use function bin2hex;
use function random_bytes;
use function strcasecmp;

/**
 * Resolves the internal {@see User} record that matches a verified
 * {@see GoogleIdentity}, linking or creating the record as needed.
 *
 * This is the single, shared entry point for turning a Google identity into a
 * SolidInvoice user. It is used by both the redirect-based OAuth login
 * (`OAuthAuthenticator`) and the Google One Tap endpoint.
 *
 * @see \SolidInvoice\UserBundle\Tests\OAuth\GoogleUserProvisionerTest
 */
final readonly class GoogleUserProvisioner implements GoogleUserProvisionerInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ToggleInterface $toggle,
    ) {
    }

    public function findOrCreate(GoogleIdentity $identity, ?User $currentUser = null, SignupMethod $signupMethod = SignupMethod::Google): ?ProvisionedUser
    {
        $repository = $this->entityManager->getRepository(User::class);

        $existing = $repository->findOneBy(['googleId' => $identity->googleId]);

        if ($existing instanceof User) {
            // Linked before unproven credentials were dropped, so they may still open the account.
            if (! $existing->isVerified() && $identity->emailVerified && strcasecmp((string) $existing->getEmail(), $identity->email) === 0) {
                return $this->claim($existing, $identity);
            }

            return new ProvisionedUser($existing, false);
        }

        $byEmail = $repository->findOneBy(['email' => $identity->email]);

        if ($byEmail instanceof User) {
            // Only ever attach a Google identity to a pre-existing account when
            // Google asserts the email address is verified. Without this check a
            // token carrying an unverified address could be used to take over an
            // account that happens to share that email.
            if (! $identity->emailVerified) {
                return null;
            }

            return $byEmail->isVerified()
                ? $this->link($byEmail, $identity, false)
                : $this->claim($byEmail, $identity);
        }

        if ($currentUser instanceof User) {
            return $this->link($currentUser, $identity, false);
        }

        if (! $this->toggle->isActive('allow_registration')) {
            return null;
        }

        $user = new User();
        $user->setEmail($identity->email);
        $user->setFirstName($identity->firstName);
        $user->setLastName($identity->lastName);
        $user->setPassword($this->unusablePassword());
        $user->setEnabled(true);
        $user->setVerified($identity->emailVerified);
        $user->setSignupMethod($signupMethod);

        return $this->link($user, $identity, true);
    }

    /**
     * Hands an account to the owner of its email address, as proven by Google.
     *
     * Nobody had proven that they own the address, so someone else may have registered it. Everything that
     * could sign them in or send them the account's notifications stops working. The new password also ends open sessions and remember-me cookies.
     */
    private function claim(User $user, GoogleIdentity $identity): ProvisionedUser
    {
        return $this->entityManager->wrapInTransaction(function () use ($user, $identity): ProvisionedUser {
            $this->deleteCredentials($user);

            $user->setPassword($this->unusablePassword());
            $user->setMobile(null);
            $user->setTotpSecret('');
            $user->enableEmailAuth(false);
            $user->setBackUpCodes([]);
            $user->setVerified(true);

            return $this->link($user, $identity, false);
        });
    }

    private function deleteCredentials(User $user): void
    {
        // These belong to a company, and all of the user's companies count here.
        $filters = $this->entityManager->getFilters();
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
                $this->entityManager->createQuery($dql)
                    ->setParameter('user', $user->getId(), UlidType::NAME)
                    ->execute();
            }
        } finally {
            if ($filtered) {
                $filters->restore(TenantFilter::NAME);
            }
        }
    }

    /**
     * These accounts sign in through Google, never with a password, but the column is non-null.
     */
    private function unusablePassword(): string
    {
        return bin2hex(random_bytes(24));
    }

    private function link(User $user, GoogleIdentity $identity, bool $isNew): ProvisionedUser
    {
        $user->setGoogleId($identity->googleId);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return new ProvisionedUser($user, $isNew);
    }
}
