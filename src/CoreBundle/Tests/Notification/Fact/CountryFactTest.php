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

namespace SolidInvoice\CoreBundle\Tests\Notification\Fact;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Notification\Fact\CountryFact;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;

final class CountryFactTest extends TestCase
{
    public function testTheCountryIsUppercased(): void
    {
        self::assertSame(['country' => 'ZA'], new CountryFact()->provide(new Company()->setCountry('za')));
        self::assertSame(['country' => 'DE'], new CountryFact()->provide(new Company()->setCountry('DE')));
    }

    #[DataProvider('invalid')]
    public function testItIsOmittedUnlessExactlyTwoLetters(?string $country): void
    {
        self::assertSame([], new CountryFact()->provide(new Company()->setCountry($country)));
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function invalid(): iterable
    {
        yield 'not set' => [null];
        yield 'empty' => [''];
        yield 'three letters' => ['ZAF'];
        yield 'digits' => ['12'];
        yield 'trailing newline' => ["ZA\n"];
    }

    public function testAnotherTenantTypeHasNoCountry(): void
    {
        self::assertSame([], new CountryFact()->provide($this->createStub(TenantInterface::class)));
    }
}
