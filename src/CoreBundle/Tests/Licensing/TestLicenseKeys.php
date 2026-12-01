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

namespace SolidInvoice\CoreBundle\Tests\Licensing;

use const JSON_THROW_ON_ERROR;
use function base64_decode;
use function base64_encode;
use function json_encode;
use function rtrim;
use function sodium_crypto_sign_detached;
use function strtr;

/**
 * Test-only Ed25519 keypair. config/services_test.php points the licensing TokenVerifier at
 * PUBLIC_KEY (kid "test"), so tests can mint entitlement tokens with sign().
 */
final class TestLicenseKeys
{
    public const string KID = 'test';

    /**
     * Standard base64, as the TokenVerifier expects.
     */
    public const string PUBLIC_KEY = '7vtXxVLHDcmxdgLgEIVugz3pA0MJvUCqVqorGmY8yYU=';

    public const string SECRET_KEY = '07L5gKEeETgC1g5jpkOg/jFzLyRuDzURvICmtfFP6DTu+1fFUscNybF2AuAQhW6DPekDQwm9QKpWqisaZjzJhQ==';

    /**
     * Signs a token the way the licensing service does: v1.<kid>.<b64url(json)>.<b64url(sig)>.
     *
     * @param array<string, mixed> $payload
     */
    public static function sign(array $payload): string
    {
        $signed = 'v1.' . self::KID . '.' . self::b64url(json_encode($payload, JSON_THROW_ON_ERROR));

        return $signed . '.' . self::b64url(sodium_crypto_sign_detached($signed, base64_decode(self::SECRET_KEY)));
    }

    private static function b64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
