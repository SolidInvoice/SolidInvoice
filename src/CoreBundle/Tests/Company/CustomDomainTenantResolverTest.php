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

use PHPUnit\Framework\TestCase;
use SolidInvoice\CoreBundle\Company\CustomDomainTenantResolver;
use SolidInvoice\CoreBundle\Company\HostType;
use SolidInvoice\CoreBundle\Company\ResolvedHost;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Listener\HostRoutingListener;
use Symfony\Component\HttpFoundation\Request;

final class CustomDomainTenantResolverTest extends TestCase
{
    public function testResolvesTheCompanyOfACustomDomain(): void
    {
        $company = new Company('Acme');

        self::assertSame($company->getId(), new CustomDomainTenantResolver()->resolve($this->request(HostType::CustomDomain, $company)));
    }

    public function testIgnoresTheDefaultHost(): void
    {
        // HostRoutingListener re-tags a custom domain as the default host when its plan lost the feature.
        self::assertNull(new CustomDomainTenantResolver()->resolve($this->request(HostType::DefaultHost, new Company('Acme'))));
    }

    public function testIgnoresARequestHostRoutingDidNotResolve(): void
    {
        self::assertNull(new CustomDomainTenantResolver()->resolve(Request::create('https://acme.example.com/')));
    }

    private function request(HostType $type, Company $company): Request
    {
        $request = Request::create('https://acme.example.com/');
        $request->attributes->set(HostRoutingListener::REQUEST_ATTR, new ResolvedHost($type, 'acme.example.com', 'https', 443, $company));

        return $request;
    }
}
