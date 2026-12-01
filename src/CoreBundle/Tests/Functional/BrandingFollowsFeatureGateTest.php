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

use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\ClientBundle\Test\Factory\ContactFactory;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\InvoiceBundle\Enum\InvoiceStatus;
use SolidInvoice\InvoiceBundle\Test\Factory\InvoiceFactory;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Finder\Finder;
use Twig\Environment;
use function file_get_contents;

#[Group('functional')]
final class BrandingFollowsFeatureGateTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testPoweredByIsHiddenWhenCustomBrandingIsEnabled(): void
    {
        [$pdf, $email] = $this->render(true);

        self::assertStringNotContainsString('Powered by', $pdf);
        self::assertStringNotContainsString('g02-powered-by', $email);
    }

    public function testPoweredByIsShownWhenCustomBrandingIsDisabled(): void
    {
        [$pdf, $email] = $this->render(false);

        self::assertStringContainsString('Powered by', $pdf);
        self::assertStringContainsString('g02-powered-by', $email);
    }

    public function testNoTemplateReadsHidePoweredBy(): void
    {
        foreach (Finder::create()->files()->in(__DIR__ . '/../../../')->name('*.twig') as $file) {
            self::assertStringNotContainsString('hide_powered_by', (string) file_get_contents($file->getPathname()), $file->getPathname());
        }
    }

    /**
     * @return array{string, string} the invoice PDF html and the invoice email html
     */
    private function render(bool $customBranding): array
    {
        self::ensureKernelShutdown();
        self::bootKernel();

        $gate = $this->createStub(FeatureGate::class);
        $gate->method('isEnabled')
            ->willReturnCallback(static fn (string $key): bool => $key === 'custom_branding' ? $customBranding : true);
        self::getContainer()->set(FeatureGate::class, $gate);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $company = $em->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);
        $this->company = $company;
        self::getContainer()->get(CompanySelector::class)->switchCompany($company->getId());

        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'USD']);
        $contact = ContactFactory::createOne(['client' => $client, 'company' => $this->company, 'email' => 'jane@example.com']);
        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => InvoiceStatus::Pending,
            'due' => CarbonImmutable::now()->addDays(14),
            'paidDate' => null,
            'archived' => null,
            'balance' => BigInteger::of(100),
            'total' => BigInteger::of(100),
            'baseTotal' => BigInteger::of(100),
            'tax' => BigInteger::of(0),
            'users' => [$contact],
        ]);

        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return [
            $twig->render('@SolidInvoiceInvoice/Templates/classic/pdf.html.twig', ['invoice' => $invoice]),
            $twig->render('@SolidInvoiceInvoice/Email/invoice.html.twig', ['invoice' => $invoice]),
        ];
    }
}
