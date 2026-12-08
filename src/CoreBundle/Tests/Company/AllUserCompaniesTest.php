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

namespace SolidInvoice\CoreBundle\Tests\Company;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidInvoice\CoreBundle\Company\AllUserCompanies;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\UserBundle\Entity\User;

#[CoversClass(AllUserCompanies::class)]
final class AllUserCompaniesTest extends TestCase
{
    public function testReturnsAllCompaniesAsList(): void
    {
        $companyA = new Company();
        $companyB = new Company();

        $user = new User();
        $user->addCompany($companyA);
        $user->addCompany($companyB);

        $companies = new AllUserCompanies()->getFor($user);

        self::assertSame([$companyA, $companyB], $companies);
        self::assertSame([0, 1], array_keys($companies));
    }

    public function testReturnsEmptyListWhenUserHasNoCompanies(): void
    {
        $user = new User();

        self::assertSame([], new AllUserCompanies()->getFor($user));
    }

    public function testReturnsListWhenBackingCollectionHasNonZeroIndexedKeys(): void
    {
        // The backing Collection is keyed by association ordinal, which can be
        // non-sequential after removals — make sure we always return list<Company>.
        $companyA = new Company();
        $companyB = new Company();

        $user = new User();
        // A removeCompany() leaves a gap in the keys of the backing collection.
        $removed = new Company();
        $user->addCompany($removed);
        $user->addCompany($companyA);
        $user->addCompany($companyB);
        $user->removeCompany($removed);

        $companies = new AllUserCompanies()->getFor($user);

        self::assertSame([$companyA, $companyB], $companies);
        self::assertSame([0, 1], array_keys($companies));
    }
}
