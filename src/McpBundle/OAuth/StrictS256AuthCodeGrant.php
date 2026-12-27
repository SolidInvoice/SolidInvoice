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

use DateInterval;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\AuthCodeGrant;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use League\OAuth2\Server\ResponseTypes\ResponseTypeInterface;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use SolidInvoice\McpBundle\Entity\OAuthAuthCode;
use SolidInvoice\McpBundle\Repository\OAuthAuthCodeRepository;

/**
 * Restricts the auth-code grant to S256 PKCE only (no plain method, no PKCE-less flows), and
 * issues tokens for the company the auth code was approved for.
 */
final class StrictS256AuthCodeGrant extends AuthCodeGrant
{
    public function __construct(
        private readonly OAuthAuthCodeRepository $authCodes,
        RefreshTokenRepositoryInterface $refreshTokenRepository,
        DateInterval $authCodeTTL,
        private readonly PendingAuthorization $pendingAuthorization,
    ) {
        parent::__construct($authCodes, $refreshTokenRepository, $authCodeTTL);
    }

    #[Override]
    public function respondToAccessTokenRequest(
        ServerRequestInterface $request,
        ResponseTypeInterface $responseType,
        DateInterval $accessTokenTTL,
    ): ResponseTypeInterface {
        $authCode = $this->findAuthCode($request);

        if ($authCode instanceof OAuthAuthCode) {
            $this->pendingAuthorization->set($authCode->getUser(), $authCode->getCompany());
        }

        try {
            return parent::respondToAccessTokenRequest($request, $responseType, $accessTokenTTL);
        } finally {
            $this->pendingAuthorization->clear();
        }
    }

    #[Override]
    public function validateAuthorizationRequest(ServerRequestInterface $request): AuthorizationRequestInterface
    {
        $codeChallenge = $this->getQueryStringParameter('code_challenge', $request);

        if ($codeChallenge === null) {
            throw OAuthServerException::invalidRequest(
                'code_challenge',
                'PKCE is required. Provide a code_challenge with code_challenge_method=S256.',
            );
        }

        $challengeMethod = $this->getQueryStringParameter('code_challenge_method', $request);

        if ($challengeMethod !== 'S256') {
            throw OAuthServerException::invalidRequest(
                'code_challenge_method',
                'Only S256 code_challenge_method is supported.',
            );
        }

        return parent::validateAuthorizationRequest($request);
    }

    /**
     * Only looks the code up. The parent grant validates it, and reports what is wrong with it.
     */
    private function findAuthCode(ServerRequestInterface $request): ?OAuthAuthCode
    {
        try {
            $payload = json_decode($this->decrypt((string) $this->getRequestParameter('code', $request)), true);
        } catch (LogicException) {
            return null;
        }

        $id = \is_array($payload) ? ($payload['auth_code_id'] ?? null) : null;

        return \is_string($id) ? $this->authCodes->findByIdentifier($id) : null;
    }
}
