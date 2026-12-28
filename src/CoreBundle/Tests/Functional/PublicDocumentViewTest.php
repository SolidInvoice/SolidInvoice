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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\CoreBundle\Action\ViewBilling;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\InvoiceBundle\Enum\InvoiceStatus;
use SolidInvoice\InvoiceBundle\Test\Factory\InvoiceFactory;
use SolidInvoice\QuoteBundle\Entity\Quote;
use SolidInvoice\QuoteBundle\Enum\QuoteStatus;
use SolidInvoice\QuoteBundle\Test\Factory\QuoteFactory;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public link of an invoice or quote opens only once the document has been issued.
 */
#[CoversClass(ViewBilling::class)]
#[Group('functional')]
final class PublicDocumentViewTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private KernelBrowser $browser;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->browser = self::createClient();
    }

    /**
     * @return iterable<string, array{InvoiceStatus|QuoteStatus, int}>
     */
    public static function statuses(): iterable
    {
        yield 'new invoice' => [InvoiceStatus::New, Response::HTTP_NOT_FOUND];
        yield 'draft invoice' => [InvoiceStatus::Draft, Response::HTTP_NOT_FOUND];
        yield 'pending invoice' => [InvoiceStatus::Pending, Response::HTTP_OK];
        yield 'paid invoice' => [InvoiceStatus::Paid, Response::HTTP_OK];
        yield 'new quote' => [QuoteStatus::New, Response::HTTP_NOT_FOUND];
        yield 'draft quote' => [QuoteStatus::Draft, Response::HTTP_NOT_FOUND];
        yield 'pending quote' => [QuoteStatus::Pending, Response::HTTP_OK];
        yield 'accepted quote' => [QuoteStatus::Accepted, Response::HTTP_OK];
    }

    #[DataProvider('statuses')]
    public function testAVisitorOnlySeesAnIssuedDocument(InvoiceStatus | QuoteStatus $status, int $expected): void
    {
        $url = $this->publicUrl($this->document($status));

        $this->browser->request('GET', $url);
        self::assertResponseStatusCodeSame($expected);

        $this->browser->request('GET', $url . '.pdf');
        self::assertResponseStatusCodeSame($expected);
    }

    public function testAMemberIsTakenToTheirDraft(): void
    {
        $invoice = $this->document(InvoiceStatus::Draft);
        $this->browser->loginUser(UserFactory::createOne(['companies' => [$this->company]]));

        $this->browser->request('GET', $this->publicUrl($invoice));
        self::assertResponseRedirects('/invoices/view/' . $invoice->getId());
    }

    private function document(InvoiceStatus | QuoteStatus $status): Invoice | Quote
    {
        return $this->inCompany($this->company, function () use ($status): Invoice | Quote {
            $attributes = [
                'company' => $this->company,
                'client' => ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'USD']),
                'status' => $status,
            ];

            return $status instanceof InvoiceStatus ? InvoiceFactory::createOne($attributes) : QuoteFactory::createOne($attributes);
        });
    }

    private function publicUrl(Invoice | Quote $document): string
    {
        return sprintf('/view/%s/%s', $document instanceof Invoice ? 'invoice' : 'quote', $document->getUuid());
    }
}
