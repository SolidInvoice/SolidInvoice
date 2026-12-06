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

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery as M;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidInvoice\CoreBundle\Company\CompanySelectorInterface;
use SolidInvoice\CoreBundle\Licensing\CompanySubjectResolver;
use Symfony\Component\Uid\Ulid;

#[CoversClass(CompanySubjectResolver::class)]
final class CompanySubjectResolverTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function testResolvesTheSelectedCompanyId(): void
    {
        $id = new Ulid();
        $selector = M::mock(CompanySelectorInterface::class);
        $selector->allows('getCompany')->andReturn($id);

        self::assertSame($id->toString(), new CompanySubjectResolver($selector)->current());
    }

    public function testNoSelectedCompany(): void
    {
        $selector = M::mock(CompanySelectorInterface::class);
        $selector->allows('getCompany')->andReturnNull();

        self::assertNull(new CompanySubjectResolver($selector)->current());
    }
}
