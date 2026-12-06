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

namespace SolidInvoice\CoreBundle\Tests\Functional;

use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use SolidInvoice\CoreBundle\Menu\AddonsMenu;
use SolidInvoice\CoreBundle\Tests\Licensing\TestLicenseKeys;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\Test\SaasKernel;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use SolidWorx\Platform\LicensingBundle\Client\LicensingClient;
use SolidWorx\Platform\LicensingBundle\Token\TokenVerifier;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RouterInterface;

#[Group('functional')]
final class AddonsMenuTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    public function testAddonsMenuShownSelfHosted(): void
    {
        $user = UserFactory::createOne(['companies' => [$this->company]]);

        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->loginUser($user);

        $client->request(Request::METHOD_GET, '/add-ons');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/add-ons"]');
        // Subject-scoped template products are bought from the template picker, not listed here.
        self::assertStringNotContainsString('Invoice template', (string) $client->getResponse()->getContent());
    }

    public function testTestKeysAndServiceUrlAreWired(): void
    {
        $container = self::getContainer();

        $verifier = $container->get(TokenVerifier::class);
        self::assertInstanceOf(TokenVerifier::class, $verifier);

        $now = Carbon::now()->getTimestamp();
        $token = TestLicenseKeys::sign([
            'app' => 'solidinvoice',
            'ins' => $container->getParameter('solidworx_platform.licensing.install_id'),
            'iat' => $now,
            'rfa' => $now + 3600,
            'exp' => $now + 7200,
            'ent' => [
                'remove_branding' => [
                    'until' => null,
                ],
            ],
        ]);

        $claims = $verifier->verify($token);
        self::assertNotNull($claims);
        self::assertArrayHasKey('remove_branding', $claims->entitlements);

        $client = $container->get(LicensingClient::class);
        self::assertSame('http://licensing.test', new ReflectionProperty(LicensingClient::class, 'serviceUrl')->getValue($client));
    }

    public function testAddonsRouteMissingInSaasMode(): void
    {
        $kernel = new SaasKernel('test', false);
        $kernel->boot();

        try {
            $container = $kernel->getContainer()->get('test.service_container');
            $router = $container->get(RouterInterface::class);
            self::assertInstanceOf(RouterInterface::class, $router);

            self::assertNull($router->getRouteCollection()->get('solidworx_licensing_addons'));
            self::assertFalse($container->has(AddonsMenu::class));
            self::assertFalse($container->has(TokenVerifier::class));
        } finally {
            $kernel->shutdown();
        }
    }
}
