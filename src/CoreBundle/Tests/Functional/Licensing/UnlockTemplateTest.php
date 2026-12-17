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

use Carbon\Carbon;
use Override;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\CoreBundle\Tests\Licensing\TestLicenseKeys;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use SolidWorx\Platform\LicensingBundle\Client\LicensingClient;
use SolidWorx\Platform\LicensingBundle\Entitlements;
use SolidWorx\Platform\LicensingBundle\Store\LicenseState;
use SolidWorx\Platform\LicensingBundle\Store\LicenseStore;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Secrets\SodiumVault;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Uid\Ulid;
use function sys_get_temp_dir;
use function uniqid;

/**
 * The locked cards in the settings picker and the confirmation page they link to. Only the licensing
 * service (MockHttpClient) and the vault location are swapped; ownership comes from a really signed token.
 */
#[Group('functional')]
final class UnlockTemplateTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private KernelBrowser $client;

    private LicenseStore $store;

    private string $vaultDir;

    private bool $catalogUp = true;

    #[Override]
    protected function setUp(): void
    {
        $user = UserFactory::createOne([
            'companies' => [$this->company],
        ]);

        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $this->client->disableReboot();

        $container = self::getContainer();

        // The catalog caches the price list for an hour; another test's list must not leak in.
        $container->get('cache.app')->delete('solidworx_licensing_products');

        $this->vaultDir = sys_get_temp_dir() . '/' . uniqid('si_unlock_', true);
        $this->store = new LicenseStore(new SodiumVault($this->vaultDir), new LockFactory(new InMemoryStore()), $this->vaultDir);
        $container->set(LicenseStore::class, $this->store);

        $container->set(LicensingClient::class, new LicensingClient(
            new MockHttpClient(fn (): JsonMockResponse => $this->catalogUp
                ? new JsonMockResponse([
                    'products' => [[
                        'product' => 'pdt_template_modern',
                        'entitlement' => 'template_modern',
                        'name' => 'Modern',
                        'price' => 800,
                        'currency' => 'USD',
                        'interval' => null,
                        'interval_count' => null,
                    ]],
                ])
                : new JsonMockResponse([], ['http_code' => 500])),
            'http://licensing.test',
            'solidinvoice',
            (string) $container->getParameter('solidworx_platform.licensing.install_id'),
        ));

        $this->client->loginUser($user);
    }

    protected function tearDown(): void
    {
        // Leave no price list behind for the tests that read the real one (AddonsFlowTest).
        self::getContainer()->get('cache.app')->delete('solidworx_licensing_products');
        new Filesystem()->remove($this->vaultDir);
        parent::tearDown();
    }

    public function testUnlockPageShowsCompanyAndPrice(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/settings/templates/modern/unlock');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h2', 'Unlock "Modern" for ' . $this->company->getName());
        self::assertSelectorTextContains('.page-body .card-body', '$8.00, one-time.');

        $form = $crawler->filter('form[action="/add-ons/template_modern/buy"]');
        self::assertCount(1, $form);
        self::assertSame('/settings?section=design', $form->filter('input[name="return_to"]')->attr('value'));
        self::assertSame($this->company->getId()->toString(), $form->filter('input[name="subject"]')->attr('value'));
        self::assertNotSame('', $form->filter('input[name="_token"]')->attr('value'));
        self::assertSelectorExists('iframe[src="/templates/preview/modern"]');
    }

    public function testBuyRefusedWhenTheCompanyChangedSinceThePageOpened(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/settings/templates/modern/unlock');
        $form = $crawler->filter('form[action="/add-ons/template_modern/buy"]')->form();
        // Another tab switched company: the page's company is no longer the selected one.
        $form['subject']->setValue(new Ulid()->toString());

        $this->client->submit($form);

        self::assertResponseRedirects('/settings?section=design');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'You switched company since opening this page.');
        self::assertSame([], $this->store->load()->pending);
    }

    public function testUnlockPageWithoutCatalogHidesPrice(): void
    {
        $this->catalogUp = false;

        $this->client->request(Request::METHOD_GET, '/settings/templates/modern/unlock');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.fw-medium');
        self::assertSelectorExists('form[action="/add-ons/template_modern/buy"]');
    }

    public function testUnlockUnknownSlug404(): void
    {
        $this->client->request(Request::METHOD_GET, '/settings/templates/nope/unlock');

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnlockDefaultSlug404(): void
    {
        $this->client->request(Request::METHOD_GET, '/settings/templates/default/unlock');

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnlockOwnedTemplateRedirects(): void
    {
        $this->own('modern');

        $this->client->request(Request::METHOD_GET, '/settings/templates/modern/unlock');

        self::assertResponseRedirects('/settings?section=design');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'This template is already unlocked.');
    }

    public function testPickerLocksUnownedTemplates(): void
    {
        $this->own('modern');

        $crawler = $this->client->request(Request::METHOD_GET, '/settings?section=design');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(9, '.template-picker input[type="radio"]');
        // Every radio is named by its label, locked or not.
        self::assertSelectorTextContains('.template-picker label[for$="_1"]', 'Classic');
        self::assertSelectorTextContains('.template-picker label[for$="_0"]', 'Default');
        self::assertSelectorNotExists('.template-picker input[value="modern"][disabled]');
        self::assertSelectorNotExists('.template-picker input[value="default"][disabled]');
        self::assertSelectorExists('.template-picker input[value="classic"][disabled]');
        self::assertSelectorExists('.template-picker a[href="/settings/templates/classic/unlock"]');
        // Every Unlock link reads the same; screen readers also hear which template it unlocks.
        self::assertSelectorTextContains('.template-picker a[href="/settings/templates/classic/unlock"] .visually-hidden', 'Classic');
        self::assertSelectorNotExists('.template-picker a[href="/settings/templates/modern/unlock"]');
        // Bought templates sit with the default, ahead of the ones still for sale.
        self::assertSame(['default', 'modern'], $crawler->filter('.template-picker > .row input[type="radio"]')->extract(['value']));
        self::assertNotContains('modern', $crawler->filter('.template-picker-group input[type="radio"]')->extract(['value']));
        self::assertSelectorCount(7, '.template-picker-group input[type="radio"]');
    }

    private function own(string $slug): void
    {
        $now = Carbon::now()->getTimestamp();
        $token = TestLicenseKeys::sign([
            'app' => 'solidinvoice',
            'ins' => (string) self::getContainer()->getParameter('solidworx_platform.licensing.install_id'),
            'iat' => $now,
            'rfa' => $now + 3600,
            'exp' => $now + 7200,
            'ent' => [
                'template_' . $slug . '@' . $this->company->getId()->toString() => ['until' => null],
            ],
        ]);

        $this->store->update(static fn (LicenseState $s): LicenseState => $s->withKeys(['SIKEY123-4567-89AB-CDEF-0123456789AB'])->withToken($token));
        $this->store->reset();
        self::getContainer()->get(Entitlements::class)->reset();
    }
}
