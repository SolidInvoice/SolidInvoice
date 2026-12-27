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

namespace SolidInvoice\PaymentBundle\Tests\Payum\Security;

use Defuse\Crypto\Key;
use Payum\Core\Bridge\Defuse\Security\DefuseCypher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidInvoice\PaymentBundle\Payum\Security\AppSecretCypher;
use function str_repeat;

#[CoversClass(AppSecretCypher::class)]
final class AppSecretCypherTest extends TestCase
{
    public function testReadsWhatPayumEncryptedWithTheSameKey(): void
    {
        $secret = Key::createNewRandomKey()->saveToAsciiSafeString();

        self::assertSame('value', new AppSecretCypher($secret)->decrypt(new DefuseCypher($secret)->encrypt('value')));
        self::assertSame('value', new DefuseCypher($secret)->decrypt(new AppSecretCypher($secret)->encrypt('value')));
    }

    public function testTakesASecretThatIsNotADefuseKey(): void
    {
        $cypher = new AppSecretCypher(str_repeat('aB3', 21));
        $encrypted = $cypher->encrypt('value');

        self::assertStringNotContainsString('value', $encrypted);
        self::assertSame('value', $cypher->decrypt($encrypted));
    }
}
