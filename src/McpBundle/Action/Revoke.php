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

namespace SolidInvoice\McpBundle\Action;

use Defuse\Crypto\Crypto;
use Defuse\Crypto\Exception\CryptoException;
use InvalidArgumentException;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Lcobucci\JWT\Validation\RequiredConstraintsViolated;
use RuntimeException;
use SensitiveParameter;
use SolidInvoice\McpBundle\Entity\McpRefreshToken;
use SolidInvoice\McpBundle\OAuth\KeyManager;
use SolidInvoice\McpBundle\Repository\McpAccessTokenRepository;
use SolidInvoice\McpBundle\Repository\McpRefreshTokenRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use function json_decode;

#[Route(path: '/oauth/revoke', name: 'mcp_oauth_revoke', methods: ['POST'])]
final readonly class Revoke
{
    public function __construct(
        private McpAccessTokenRepository $accessTokenRepository,
        private McpRefreshTokenRepository $refreshTokenRepository,
        private KeyManager $keyManager,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $token = (string) $request->request->get('token', '');

        if ($token === '') {
            return new JsonResponse(['error' => 'invalid_request'], Response::HTTP_BAD_REQUEST);
        }

        // The two kinds of token look nothing alike, so token_type_hint is not needed to tell them apart.
        if (! $this->tryRevokeAccessToken($token)) {
            $this->revokeRefreshToken($token);
        }

        // RFC 7009 prescribes 200 OK for unknown tokens.
        return new Response('', Response::HTTP_OK);
    }

    private function tryRevokeAccessToken(#[SensitiveParameter] string $token): bool
    {
        try {
            $signer = new Sha256();
            $verificationKey = InMemory::file($this->keyManager->getPublicKeyPath());

            $config = Configuration::forAsymmetricSigner(
                $signer,
                InMemory::plainText('empty', 'empty'),
                $verificationKey,
            );

            $parsed = $config->parser()->parse($token);

            if (! $parsed instanceof UnencryptedToken) {
                return false;
            }

            // Reject forged or tampered tokens before trusting any claim — the
            // revocation endpoint is unauthenticated (RFC 7009), so verifying
            // the RS256 signature is the only thing binding the request to a
            // legitimate token.
            $config->validator()->assert($parsed, new SignedWith($signer, $verificationKey));

            $jti = $parsed->claims()->get('jti');

            if (! \is_string($jti) || $jti === '') {
                return false;
            }

            $this->accessTokenRepository->revokeAccessToken($jti);

            return true;
        } catch (RequiredConstraintsViolated | InvalidArgumentException | RuntimeException) {
            return false;
        }
    }

    /**
     * Also revokes the access token that was issued with it, as RFC 7009 recommends.
     */
    private function revokeRefreshToken(#[SensitiveParameter] string $token): void
    {
        try {
            // What the app holds is not the stored identifier, but the encrypted payload that contains it.
            $payload = json_decode(Crypto::decryptWithPassword($token, $this->keyManager->getEncryptionKey()), true);
        } catch (CryptoException) {
            return;
        }

        $refreshToken = $this->refreshTokenRepository->findOneBy(['identifier' => $payload['refresh_token_id'] ?? '']);

        if ($refreshToken instanceof McpRefreshToken) {
            $refreshToken->getMcpAccessToken()->revoke();
            $this->refreshTokenRepository->revokeRefreshToken($refreshToken->getIdentifier());
        }
    }
}
