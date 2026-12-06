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

namespace SolidInvoice\CoreBundle\Tests\Form\Type;

use Override;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\NullLogger;
use SolidInvoice\CoreBundle\Company\CompanySelectorInterface;
use SolidInvoice\CoreBundle\Form\Type\InvoiceTemplateType;
use SolidInvoice\CoreBundle\Templates\BillingDocumentType;
use SolidInvoice\CoreBundle\Templates\BillingTemplateRegistry;
use SolidInvoice\CoreBundle\Templates\BillingTemplateResolver;
use SolidInvoice\CoreBundle\Tests\Licensing\TestLicenseKeys;
use SolidWorx\Platform\LicensingBundle\Client\LicensingClient;
use SolidWorx\Platform\LicensingBundle\Entitlements;
use SolidWorx\Platform\LicensingBundle\LicenseRefresher;
use SolidWorx\Platform\LicensingBundle\ProductCatalog;
use SolidWorx\Platform\LicensingBundle\Store\LicenseState;
use SolidWorx\Platform\LicensingBundle\Store\LicenseStore;
use SolidWorx\Platform\LicensingBundle\Token\TokenVerifier;
use Symfony\Bundle\FrameworkBundle\Secrets\SodiumVault;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Uid\Ulid;
use function array_column;
use function array_keys;
use function array_map;
use function dirname;
use function sprintf;
use function sys_get_temp_dir;
use function uniqid;

#[CoversClass(InvoiceTemplateType::class)]
#[AllowMockObjectsWithoutExpectations]
final class InvoiceTemplateTypeTest extends TypeTestCase
{
    private string $invoiceDir;

    private const int NOW = 1_800_000_000;

    private Filesystem $filesystem;

    /**
     * Null: licensing is not loaded (SaaS mode). Otherwise the slugs the company owns.
     *
     * @var list<string>|null
     */
    private ?array $owned = null;

    private ?ProductCatalog $catalog = null;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->invoiceDir = sys_get_temp_dir() . '/' . uniqid('invoice_template_type_', true) . '/invoice';
        $this->dispatcher = $this->createStub(EventDispatcherInterface::class);

        foreach (['sleek', 'bold'] as $slug) {
            foreach (['pdf', 'email', 'preview'] as $channel) {
                $this->filesystem->dumpFile(sprintf('%s/%s/%s.html.twig', $this->invoiceDir, $slug, $channel), $slug);
            }
        }

        parent::setUp();
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove(dirname($this->invoiceDir));

        parent::tearDown();
    }

    /**
     * @return list<PreloadedExtension>
     */
    #[Override]
    protected function getExtensions(): array
    {
        $registry = new BillingTemplateRegistry([
            BillingDocumentType::Invoice->value => $this->invoiceDir,
        ]);

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => '/unlock/' . $parameters['slug']);

        $company = new Ulid();
        $companySelector = $this->createStub(CompanySelectorInterface::class);
        $companySelector->method('getCompany')->willReturn($company);

        return [
            new PreloadedExtension([new InvoiceTemplateType(
                $registry,
                new IdentityTranslator(),
                $urlGenerator,
                $companySelector,
                null === $this->owned ? null : $this->entitlements($this->owned, $company->toString()),
                $this->catalog,
            )], []),
        ];
    }

    public function testUnownedTemplatesAreDisabledWithAnUnlockUrl(): void
    {
        $view = $this->licensed(['sleek'])->create(InvoiceTemplateType::class, BillingTemplateRegistry::DEFAULT_SLUG)->createView();

        self::assertSame(['bold'], array_keys($view->vars['locked']));
        self::assertSame('/unlock/bold', $view->vars['locked']['bold']['unlock_url']);
        self::assertNull($view->vars['locked']['bold']['offer']);
        self::assertSame(
            [BillingTemplateRegistry::DEFAULT_SLUG => false, 'bold' => true, 'sleek' => false],
            array_column(array_map(static fn ($child): array => [$child->vars['value'], $child->vars['disabled']], $view->children), 1, 0),
        );
    }

    public function testThePriceListIsFetchedOnceNoMatterHowManyTemplatesAreLocked(): void
    {
        $requests = 0;
        $this->catalog = new ProductCatalog(
            new LicensingClient(new MockHttpClient(static function () use (&$requests): JsonMockResponse {
                ++$requests;

                return new JsonMockResponse([], ['http_code' => 500]);
            }), 'https://licensing.test', 'solidinvoice', 'install-1'),
            new ArrayAdapter(),
        );

        $view = $this->licensed([])->create(InvoiceTemplateType::class, BillingTemplateRegistry::DEFAULT_SLUG)->createView();

        self::assertSame(['bold', 'sleek'], array_keys($view->vars['locked']));
        self::assertSame(1, $requests);
    }

    public function testNothingIsLockedWithoutTheLicensingBundle(): void
    {
        $view = $this->factory->create(InvoiceTemplateType::class, BillingTemplateRegistry::DEFAULT_SLUG)->createView();

        self::assertSame([], $view->vars['locked']);

        foreach ($view->children as $child) {
            self::assertFalse($child->vars['disabled']);
        }
    }

    public function testResavingWithAStillSelectedButNowUnownedTemplateDoesNotError(): void
    {
        // The browser omits a disabled radio, so the field arrives empty and falls back to the default.
        $form = $this->licensed([])->create(InvoiceTemplateType::class, 'bold', ['required' => false]);
        $form->submit(null);

        self::assertTrue($form->isValid());
        self::assertSame(BillingTemplateRegistry::DEFAULT_SLUG, $form->getData());

        // A hand-crafted post of the locked slug is still a valid choice; rendering falls back at resolve time.
        $form = $this->licensed([])->create(InvoiceTemplateType::class, 'bold', ['required' => false]);
        $form->submit('bold');

        self::assertTrue($form->isValid());
    }

    /**
     * A form factory whose type sees the licensing bundle, with the company owning the given slugs.
     *
     * @param list<string> $owned
     */
    private function licensed(array $owned): FormFactoryInterface
    {
        $this->owned = $owned;

        return Forms::createFormFactoryBuilder()->addExtensions($this->getExtensions())->getFormFactory();
    }

    /**
     * Entitlements is final, so build a real one over a signed token (no keys: it never calls out).
     *
     * @param list<string> $slugs
     */
    private function entitlements(array $slugs, string $company): Entitlements
    {
        $dir = dirname($this->invoiceDir) . '/vault';
        $clock = new MockClock('@' . self::NOW);
        $store = new LicenseStore(new SodiumVault($dir), new LockFactory(new InMemoryStore()), $dir);
        $ent = [];

        foreach ($slugs as $slug) {
            $ent[BillingTemplateResolver::entitlement($slug) . '@' . $company] = [
                'until' => null,
            ];
        }

        $store->update(static fn (): LicenseState => new LicenseState([], TestLicenseKeys::sign([
            'app' => 'solidinvoice',
            'ins' => 'install-1',
            'ent' => $ent,
            'iat' => self::NOW,
            'rfa' => self::NOW + 86400,
            'exp' => self::NOW + 604800,
        ])));

        $verifier = new TokenVerifier([TestLicenseKeys::KID => TestLicenseKeys::PUBLIC_KEY], 'solidinvoice', 'install-1', $clock);
        $refresher = new LicenseRefresher(
            $store,
            new LicensingClient(new MockHttpClient(), 'https://licensing.test', 'solidinvoice', 'install-1'),
            $verifier,
            $clock,
            new RequestContext(),
            'App',
            new NullLogger(),
        );

        return new Entitlements($store, $refresher, $verifier, $clock, new ArrayAdapter(clock: $clock), new NullLogger());
    }

    public function testChoicesAreTheDefaultPlusEveryDiscoveredTemplate(): void
    {
        $view = $this->factory->create(InvoiceTemplateType::class, BillingTemplateRegistry::DEFAULT_SLUG)->createView();

        self::assertSame(
            [BillingTemplateRegistry::DEFAULT_SLUG, 'bold', 'sleek'],
            array_map(static fn ($child): mixed => $child->vars['value'], $view->children),
        );
    }

    public function testDoesNotGrowAPlaceholderChoiceWhenNotRequired(): void
    {
        // The settings form builds every field with required=false
        // (SettingsType); without an explicit placeholder=false that adds an
        // empty placeholder radio, whose empty slug the picker widget cannot
        // build a preview URL for.
        $view = $this->factory->create(InvoiceTemplateType::class, BillingTemplateRegistry::DEFAULT_SLUG, [
            'required' => false,
        ])->createView();

        foreach ($view->children as $child) {
            self::assertNotSame('', $child->vars['value']);
        }

        self::assertCount(3, $view->children);
    }

    public function testSubmittingNothingFallsBackToTheDefaultTemplate(): void
    {
        $form = $this->factory->create(InvoiceTemplateType::class, null, ['required' => false]);

        $form->submit(null);

        self::assertSame(BillingTemplateRegistry::DEFAULT_SLUG, $form->getData());
    }
}
