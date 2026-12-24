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

namespace SolidInvoice\InvoiceBundle\Tests\Listener\Mailer;

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery as M;
use PHPUnit\Framework\TestCase;
use SolidInvoice\ClientBundle\Repository\ClientRepository;
use SolidInvoice\CoreBundle\Contracts\PaidSubscriptionGateInterface;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Pdf\Generator;
use SolidInvoice\CoreBundle\Templates\BillingTemplateRegistry;
use SolidInvoice\CoreBundle\Templates\BillingTemplateRenderer;
use SolidInvoice\CoreBundle\Templates\BillingTemplateResolver;
use SolidInvoice\CoreBundle\Test\Traits\EventListenerAttributeTrait;
use SolidInvoice\InvoiceBundle\Email\InvoiceEmail;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\InvoiceBundle\Listener\Mailer\InvoicePdfListener;
use SolidInvoice\SettingsBundle\SystemConfig;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Toggler\ToggleInterface;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Part\DataPart;
use Twig\Environment;

final class InvoicePdfListenerTest extends TestCase
{
    use EventListenerAttributeTrait;

    use MockeryPHPUnitIntegration;

    public function testListener(): void
    {
        $invoice = new Invoice();
        $invoice->setCompany(new Company());

        $mailer = M::mock(MailerInterface::class);
        $mailer->shouldReceive('send');

        $twig = M::mock(Environment::class);
        $twig->shouldReceive('render')
            ->once()
            ->with('@SolidInvoiceInvoice/Pdf/invoice.html.twig', ['invoice' => $invoice])
            ->andReturn('<p>Invoice #1</p>');

        $pdf = M::mock(Generator::class);
        $pdf->shouldReceive('canPrintPdf')
            ->andReturnTrue();

        $pdf->shouldReceive('generate')
            ->with('<p>Invoice #1</p>')
            ->andReturn('PDF: Invoice #1');

        $clientRepository = M::mock(ClientRepository::class);
        $clientRepository->shouldReceive('initializeArchived')
            ->once()
            ->with($invoice->getClient());

        $listener = new InvoicePdfListener($pdf, $clientRepository, $twig, $this->createTemplateResolver());

        $message = new InvoiceEmail($invoice);
        $listener(new MessageEvent($message, Envelope::create($message), 'smtp'));

        self::assertEquals(
            [new DataPart('PDF: Invoice #1', sprintf('invoice_%s.pdf', $invoice->getId()), 'application/pdf')],
            $message->getAttachments()
        );
    }

    public function testEvents(): void
    {
        self::assertSame([MessageEvent::class], \array_keys(self::listenedEvents(InvoicePdfListener::class)));
    }

    /**
     * A resolver with the SaaS toggle off, which always resolves the built-in
     * default template.
     */
    private function createTemplateResolver(): BillingTemplateResolver
    {
        $systemConfig = M::mock(SystemConfig::class);
        $systemConfig->allows('get')->andReturnNull();

        $toggle = M::mock(ToggleInterface::class);
        $toggle->allows('isActive')->with('saas_enabled')->andReturnFalse();

        return new BillingTemplateResolver(
            new BillingTemplateRegistry([]),
            $systemConfig,
            M::mock(FeatureGate::class),
            M::mock(PaidSubscriptionGateInterface::class),
            $toggle,
            $this->createStub(BillingTemplateRenderer::class),
        );
    }
}
