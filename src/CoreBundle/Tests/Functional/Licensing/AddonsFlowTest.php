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

namespace SolidInvoice\CoreBundle\Tests\Functional\Licensing;

use const JSON_THROW_ON_ERROR;
use const PHP_URL_PATH;
use Carbon\Carbon;
use Override;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\CoreBundle\Tests\Licensing\TestLicenseKeys;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use SolidWorx\Platform\LicensingBundle\Client\LicensingClient;
use SolidWorx\Platform\LicensingBundle\Entitlements;
use SolidWorx\Platform\LicensingBundle\Scheduler\RefreshLicensesTask;
use SolidWorx\Platform\LicensingBundle\Store\LicenseState;
use SolidWorx\Platform\LicensingBundle\Store\LicenseStore;
use SolidWorx\Platform\LicensingBundle\Store\PendingPurchase;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Secrets\SodiumVault;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use function array_filter;
use function array_values;
use function json_decode;
use function parse_url;
use function sys_get_temp_dir;
use function uniqid;

/**
 * The add-ons flows end to end: real controller, refresher, store and token verifier; only the
 * licensing service (MockHttpClient) and the vault location (a temp dir per test) are swapped.
 */
#[Group('functional')]
final class AddonsFlowTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private const string KEY = 'SIKEY123-4567-89AB-CDEF-0123456789AB';

    private const string PREFIX = 'SIKEY123';

    private const string SESSION = 'cs_test_123';

    private const string CHECKOUT_URL = 'https://checkout.test/pay/cs_test_123';

    private KernelBrowser $client;

    private LicenseStore $store;

    private string $vaultDir;

    /**
     * @var array<string, callable(array<mixed>): JsonMockResponse>
     */
    private array $routes = [];

    /**
     * @var list<array{path: string, body: array<mixed>}>
     */
    private array $requests = [];

    #[Override]
    protected function setUp(): void
    {
        $user = UserFactory::createOne([
            'companies' => [$this->company],
        ]);

        self::ensureKernelShutdown();
        $this->client = self::createClient();
        // Keep the swapped services across requests.
        $this->client->disableReboot();

        $container = self::getContainer();

        // The real config dir (var/cache/test/config) is shared by every test and paratest worker.
        $this->vaultDir = sys_get_temp_dir() . '/' . uniqid('si_licensing_', true);
        $this->store = new LicenseStore(new SodiumVault($this->vaultDir), new LockFactory(new InMemoryStore()), $this->vaultDir);
        $container->set(LicenseStore::class, $this->store);

        $http = new MockHttpClient(function (string $method, string $url, array $options): JsonMockResponse {
            $path = (string) parse_url($url, PHP_URL_PATH);
            self::assertStringStartsWith('http://licensing.test/', $url);

            // The add-ons page reads the price list on every view; keep it out of the request log.
            if ($path === '/v1/apps/solidinvoice/products') {
                return new JsonMockResponse([
                    'products' => [[
                        'product' => 'pdt_remove_branding',
                        'entitlement' => 'remove_branding',
                        'name' => 'Remove Branding',
                        'price' => 4000,
                        'currency' => 'USD',
                        'interval' => 'year',
                        'interval_count' => 1,
                    ]],
                ]);
            }

            $body = json_decode($options['body'] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
            $this->requests[] = [
                'path' => $path,
                'body' => $body,
            ];

            $handler = $this->routes[$path] ?? self::fail('Unexpected licensing request: ' . $path);

            return $handler($body);
        });

        $container->set(LicensingClient::class, new LicensingClient(
            $http,
            'http://licensing.test',
            'solidinvoice',
            $this->installId(),
        ));

        $this->client->loginUser($user);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->vaultDir);
        parent::tearDown();
    }

    public function testBuyReturnClaimActivatesBranding(): void
    {
        $this->routes['/v1/checkouts'] = static fn (): JsonMockResponse => new JsonMockResponse([
            'session_id' => self::SESSION,
            'claim_secret' => 'secret',
            'checkout_url' => self::CHECKOUT_URL,
        ]);
        $this->routes['/v1/checkouts/' . self::SESSION . '/claim'] = fn (): JsonMockResponse => new JsonMockResponse($this->licenseResponse(withKey: true));
        $this->routes['/v1/licenses/verify'] = fn (): JsonMockResponse => new JsonMockResponse($this->licenseResponse());

        $crawler = $this->client->request(Request::METHOD_GET, '/add-ons');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.page-body .card', '$40.00 / year');
        $this->client->submit($crawler->filter('form[action="/add-ons/remove_branding/buy"]')->form());

        self::assertResponseRedirects(self::CHECKOUT_URL);
        self::assertSame('/v1/checkouts', $this->requests[0]['path']);
        self::assertSame('remove_branding', $this->requests[0]['body']['entitlement']);
        self::assertSame('pdt_remove_branding', $this->requests[0]['body']['product']);
        self::assertSame('http://localhost/add-ons/return', $this->requests[0]['body']['return_url']);
        self::assertSame($this->installId(), $this->requests[0]['body']['install_id']);
        self::assertCount(1, $this->state()->pending);

        $this->client->request(Request::METHOD_GET, '/add-ons/return?licensing_session=' . self::SESSION);
        self::assertResponseRedirects('/add-ons');
        self::assertSame('/v1/checkouts/' . self::SESSION . '/claim', $this->requests[1]['path']);
        self::assertSame('secret', $this->requests[1]['body']['claim_secret']);
        $this->assertNoKeyLeaked();

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.page-body .card .badge', 'Active');
        self::assertSelectorTextContains('.page-body .card code', self::PREFIX);
        self::assertSelectorTextContains('body', 'Your add-on is now active.');
        $this->assertNoKeyLeaked();

        $state = $this->state();
        self::assertSame([self::KEY], $state->keys);
        self::assertSame([], $state->pending);
        self::assertTrue($this->brandingRemovable());
    }

    public function testReturnWithUnknownSessionStoresNothing(): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withPending([
            new PendingPurchase(self::SESSION, 'secret', 'remove_branding', Carbon::now()->getTimestamp()),
        ]));
        $before = $this->state();

        $this->client->request(Request::METHOD_GET, '/add-ons/return?licensing_session=cs_someone_else');

        self::assertResponseRedirects('/add-ons');
        self::assertSame([], $this->requests);
        self::assertEquals($before, $this->state());
    }

    public function testReturnNotReadyShowsActivatingThenCronClaims(): void
    {
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withPending([
            new PendingPurchase(self::SESSION, 'secret', 'remove_branding', Carbon::now()->getTimestamp()),
        ]));
        $this->routes['/v1/checkouts/' . self::SESSION . '/claim'] = static fn (): JsonMockResponse => new JsonMockResponse([
            'error' => 'not_ready',
        ], [
            'http_code' => 409,
        ]);

        $this->client->request(Request::METHOD_GET, '/add-ons/return?licensing_session=' . self::SESSION);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Activating your license');
        self::assertSelectorExists('meta[http-equiv="refresh"][content*="attempt=2"]');
        self::assertCount(1, $this->state()->pending);
        self::assertSame([], $this->state()->keys);

        $this->routes['/v1/checkouts/' . self::SESSION . '/claim'] = fn (): JsonMockResponse => new JsonMockResponse($this->licenseResponse(withKey: true));
        $this->routes['/v1/licenses/verify'] = fn (): JsonMockResponse => new JsonMockResponse($this->licenseResponse());

        self::getContainer()->get(RefreshLicensesTask::class)();

        $state = $this->state();
        self::assertSame([self::KEY], $state->keys);
        self::assertSame([], $state->pending);
        self::assertTrue($this->brandingRemovable());

        $this->client->request(Request::METHOD_GET, '/add-ons');
        self::assertSelectorTextContains('.page-body .card .badge', 'Active');
        $this->assertNoKeyLeaked();
    }

    public function testRestoreInvalidKeyShowsErrorAndStoresNothing(): void
    {
        $this->routes['/v1/licenses/verify'] = fn (): JsonMockResponse => new JsonMockResponse([
            'token' => $this->token([]),
            'entitlements' => [],
            'keys' => [[
                'key_prefix' => self::PREFIX,
                'entitlement' => null,
                'status' => 'invalid',
            ]],
        ]);

        $crawler = $this->client->request(Request::METHOD_GET, '/add-ons');
        $this->client->submit($crawler->filter('form[action="/add-ons/restore"]')->form([
            'license_key' => self::KEY,
        ]));

        self::assertResponseRedirects('/add-ons');
        self::assertSame([self::KEY], $this->requests[0]['body']['license_keys']);
        $this->assertNoKeyLeaked();

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'That license key could not be added.');
        $this->assertNoKeyLeaked();

        self::assertSame([], $this->state()->keys);
        self::assertFalse($this->brandingRemovable());
    }

    public function testRemoveDeactivatesAndBrandingReturns(): void
    {
        $this->storeActiveKey();
        self::assertTrue($this->brandingRemovable());

        $this->routes['/v1/licenses/verify'] = fn (): JsonMockResponse => new JsonMockResponse($this->licenseResponse());
        $this->routes['/v1/licenses/deactivate'] = static fn (): JsonMockResponse => new JsonMockResponse([]);

        $crawler = $this->client->request(Request::METHOD_GET, '/add-ons');
        $this->client->submit($crawler->filter('form[action="/add-ons/' . self::PREFIX . '/remove"]')->form());

        self::assertResponseRedirects('/add-ons');
        $deactivate = array_values(array_filter($this->requests, static fn (array $r): bool => $r['path'] === '/v1/licenses/deactivate'));
        self::assertCount(1, $deactivate);
        self::assertSame(self::KEY, $deactivate[0]['body']['license_key']);
        self::assertSame($this->installId(), $deactivate[0]['body']['install_id']);

        $state = $this->state();
        self::assertSame([], $state->keys);
        self::assertNull($state->token);
        self::assertFalse($this->brandingRemovable());

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'The license key has been removed from this installation.');
        $this->assertNoKeyLeaked();
    }

    public function testManageRedirectsToPortal(): void
    {
        $this->storeActiveKey();
        $this->routes['/v1/licenses/verify'] = fn (): JsonMockResponse => new JsonMockResponse($this->licenseResponse());
        $this->routes['/v1/licenses/portal'] = static fn (): JsonMockResponse => new JsonMockResponse([
            'url' => 'https://portal.test/session/abc',
        ]);

        $crawler = $this->client->request(Request::METHOD_GET, '/add-ons');
        $this->client->submit($crawler->filter('form[action="/add-ons/manage"]')->form());

        self::assertResponseRedirects('https://portal.test/session/abc');
        $portal = array_values(array_filter($this->requests, static fn (array $r): bool => $r['path'] === '/v1/licenses/portal'));
        self::assertCount(1, $portal);
        self::assertSame(self::KEY, $portal[0]['body']['license_key']);
        $this->assertNoKeyLeaked();
    }

    private function storeActiveKey(): void
    {
        $token = $this->token([
            'remove_branding' => [
                'until' => null,
            ],
        ]);
        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withKeys([self::KEY])->withToken($token));
    }

    /**
     * @param array<string, mixed> $ent
     */
    private function token(array $ent): string
    {
        $now = Carbon::now()->getTimestamp();

        return TestLicenseKeys::sign([
            'app' => 'solidinvoice',
            'ins' => $this->installId(),
            'iat' => $now,
            'rfa' => $now + 3600,
            'exp' => $now + 7200,
            'ent' => $ent,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function licenseResponse(bool $withKey = false): array
    {
        return [
            'token' => $this->token([
                'remove_branding' => [
                    'until' => null,
                ],
            ]),
            'entitlements' => ['remove_branding'],
            'keys' => [[
                'key' => $withKey ? self::KEY : null,
                'key_prefix' => self::PREFIX,
                'entitlement' => 'remove_branding',
                'status' => 'active',
            ]],
        ];
    }

    private function installId(): string
    {
        $installId = self::getContainer()->getParameter('solidworx_platform.licensing.install_id');
        self::assertIsString($installId);

        return $installId;
    }

    private function state(): LicenseState
    {
        $this->store->reset();

        return $this->store->load();
    }

    /**
     * What `feature_enabled('custom_branding')` answers; Entitlements memoises per request, so reset it first.
     */
    private function brandingRemovable(): bool
    {
        $container = self::getContainer();
        $this->store->reset();
        $container->get(Entitlements::class)->reset();

        return $container->get('test.' . FeatureGate::class)->isEnabled('custom_branding');
    }

    private function assertNoKeyLeaked(): void
    {
        self::assertStringNotContainsString(self::KEY, (string) $this->client->getResponse()->getContent());
    }
}
