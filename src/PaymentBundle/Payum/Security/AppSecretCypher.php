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

namespace SolidInvoice\PaymentBundle\Payum\Security;

use Defuse\Crypto\Crypto;
use Defuse\Crypto\Exception\BadFormatException;
use Defuse\Crypto\Key;
use Override;
use Payum\Core\Security\CypherInterface;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Encrypts the saved gateway settings with the app secret, whatever its format.
 *
 * The installer generates a Defuse key, the only format Payum's own cypher takes. The Helm chart generates
 * random text and an admin can set any value, so anything else is used as a password.
 *
 * @see \SolidInvoice\PaymentBundle\Tests\Payum\Security\AppSecretCypherTest
 */
#[AsDecorator('payum.dynamic_gateways.cypher')]
final readonly class AppSecretCypher implements CypherInterface
{
    public function __construct(
        #[SensitiveParameter]
        #[Autowire(env: 'SOLIDINVOICE_APP_SECRET')]
        private string $secret,
    ) {
    }

    #[Override]
    public function encrypt($value): string
    {
        $key = $this->key();

        return $key instanceof Key ? Crypto::encrypt($value, $key) : Crypto::encryptWithPassword($value, $this->secret);
    }

    #[Override]
    public function decrypt($value): string
    {
        $key = $this->key();

        return $key instanceof Key ? Crypto::decrypt($value, $key) : Crypto::decryptWithPassword($value, $this->secret);
    }

    private function key(): ?Key
    {
        try {
            return Key::loadFromAsciiSafeString($this->secret);
        } catch (BadFormatException) {
            return null;
        }
    }
}
