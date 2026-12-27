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
use League\OAuth2\Server\Grant\RefreshTokenGrant;
use League\OAuth2\Server\ResponseTypes\ResponseTypeInterface;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use SolidInvoice\McpBundle\Entity\McpRefreshToken;
use SolidInvoice\McpBundle\Repository\McpRefreshTokenRepository;

/**
 * Issues refreshed tokens for the company of the access token they replace.
 */
final class CompanyRefreshTokenGrant extends RefreshTokenGrant
{
    public function __construct(
        private readonly McpRefreshTokenRepository $refreshTokens,
        private readonly PendingAuthorization $pendingAuthorization,
    ) {
        parent::__construct($refreshTokens);
    }

    #[Override]
    public function respondToAccessTokenRequest(
        ServerRequestInterface $request,
        ResponseTypeInterface $responseType,
        DateInterval $accessTokenTTL,
    ): ResponseTypeInterface {
        try {
            return parent::respondToAccessTokenRequest($request, $responseType, $accessTokenTTL);
        } finally {
            $this->pendingAuthorization->clear();
        }
    }

    #[Override]
    protected function validateOldRefreshToken(ServerRequestInterface $request, string $clientId): array
    {
        $payload = parent::validateOldRefreshToken($request, $clientId);

        $refreshToken = $this->refreshTokens->findOneBy(['identifier' => $payload['refresh_token_id']]);

        if ($refreshToken instanceof McpRefreshToken) {
            $accessToken = $refreshToken->getMcpAccessToken();
            $this->pendingAuthorization->set($accessToken->getUser(), $accessToken->getCompany());
        }

        return $payload;
    }
}
