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

namespace SolidInvoice\McpBundle\Repository;

use Carbon\CarbonImmutable;
use Doctrine\Persistence\ManagerRegistry;
use InvalidArgumentException;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Exception\UniqueTokenIdentifierConstraintViolationException;
use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;
use LogicException;
use SensitiveParameter;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\McpBundle\Entity\ConsentGrant;
use SolidInvoice\McpBundle\Entity\McpAccessToken;
use SolidInvoice\McpBundle\Entity\OAuthClient;
use SolidInvoice\McpBundle\OAuth\PendingAuthorization;
use SolidInvoice\UserBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use Symfony\Component\Uid\Ulid;

/**
 * @extends EntityRepository<McpAccessToken>
 */
final class McpAccessTokenRepository extends EntityRepository implements AccessTokenRepositoryInterface
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly ConsentGrantRepository $consentGrantRepository,
        private readonly PendingAuthorization $pendingAuthorization,
    ) {
        parent::__construct($registry, McpAccessToken::class);
    }

    public function getNewToken(
        ClientEntityInterface $clientEntity,
        array $scopes,
        ?string $userIdentifier = null,
    ): AccessTokenEntityInterface {
        if (! $clientEntity instanceof OAuthClient) {
            throw new InvalidArgumentException('Expected OAuthClient instance.');
        }

        $token = new McpAccessToken();
        $token->setOAuthClient($clientEntity);

        $scopeValues = [];

        foreach ($scopes as $scope) {
            if ($scope instanceof ScopeEntityInterface) {
                $token->addScope($scope);
                $scopeValues[] = $scope->getIdentifier();
            }
        }

        $token->setScopeValues($scopeValues);

        if ($userIdentifier !== null && $userIdentifier !== '') {
            try {
                $userUlid = Ulid::fromString($userIdentifier);
            } catch (InvalidArgumentException) {
                $userUlid = null;
            }

            if ($userUlid instanceof Ulid) {
                $user = $this->getEntityManager()
                    ->getReference(User::class, $userUlid);
                $token->setUser($user);
            }
        }

        return $token;
    }

    public function persistNewAccessToken(AccessTokenEntityInterface $accessTokenEntity): void
    {
        if (! $accessTokenEntity instanceof McpAccessToken) {
            throw new InvalidArgumentException('Expected McpAccessToken instance.');
        }

        $this->bindCompanyIfMissing($accessTokenEntity);

        if ($this->findOneBy(['jti' => $accessTokenEntity->getIdentifier()]) !== null) {
            throw UniqueTokenIdentifierConstraintViolationException::create();
        }

        $this->save($accessTokenEntity);
    }

    public function revokeAccessToken(string $tokenId): void
    {
        $token = $this->findOneBy(['jti' => $tokenId]);

        if ($token instanceof McpAccessToken) {
            $token->revoke();
            $this->save($token);
        }
    }

    public function isAccessTokenRevoked(string $tokenId): bool
    {
        $token = $this->findOneBy(['jti' => $tokenId]);

        if (! $token instanceof McpAccessToken) {
            return true;
        }

        return $token->isRevoked();
    }

    public function findByJti(string $jti): ?McpAccessToken
    {
        return $this->findOneBy(['jti' => $jti]);
    }

    /**
     * Record that the token was used now. Uses a direct UPDATE to avoid flushing
     * unrelated pending changes on the EM and to keep the happy-path cheap.
     */
    public function touch(#[SensitiveParameter] McpAccessToken $token): void
    {
        $this->getEntityManager()->createQueryBuilder()
            ->update(McpAccessToken::class, 't')
            ->set('t.lastUsedAt', ':now')
            ->where('t.jti = :jti')
            ->setParameter('now', CarbonImmutable::now())
            ->setParameter('jti', $token->getJti())
            ->getQuery()
            ->execute();
    }

    private function bindCompanyIfMissing(#[SensitiveParameter] McpAccessToken $accessToken): void
    {
        if ($accessToken->hasCompany()) {
            return;
        }

        $company = $this->pendingAuthorization->getCompany();

        if (! $company instanceof Company) {
            throw new LogicException('Cannot persist access token without a pending company binding.');
        }

        if (! $this->consentGrantRepository->findGrant($accessToken->getOAuthClient(), $accessToken->getUser(), $company) instanceof ConsentGrant) {
            throw OAuthServerException::invalidGrant('Access for this company is no longer authorized.');
        }

        $accessToken->setCompany($company);
    }
}
