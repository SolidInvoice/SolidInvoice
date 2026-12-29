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

namespace SolidInvoice\InvoiceBundle\Tests\Twig\Components;

use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\ClientBundle\Test\Factory\ContactFactory;
use SolidInvoice\CoreBundle\Test\LiveComponentTest;
use SolidInvoice\InvoiceBundle\DTO\InvoiceFormDTO;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\InvoiceBundle\Entity\Line;
use SolidInvoice\InvoiceBundle\Enum\InvoiceStatus;
use SolidInvoice\InvoiceBundle\Enum\PaymentTerms;
use SolidInvoice\InvoiceBundle\Manager\InvoiceFormManager;
use SolidInvoice\InvoiceBundle\Model\Graph;
use SolidInvoice\InvoiceBundle\Twig\Components\CreateInvoice;
use SolidInvoice\TaxBundle\Entity\Tax;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Workflow\WorkflowInterface;

final class CreateInvoiceTest extends LiveComponentTest
{
    public function testCreateInvoice(): void
    {
        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto]
        )->actingAs($this->getUser());

        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($component->render()->toString()));
    }

    public function testPresetPaymentTermsFillInAndLockTheDueDate(): void
    {
        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-31');

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto]
        )->actingAs($this->getUser());

        $component->set('invoice.paymentTerms', PaymentTerms::Net30->value);

        self::assertSame('2021-03-02', $component->component()->formValues['due']);
        self::assertMatchesRegularExpression('/name="invoice\[due\]"\s+readonly/', $component->render()->toString());

        $component->set('invoice.invoiceDate', '2021-02-01');

        self::assertSame('2021-03-03', $component->component()->formValues['due']);

        // Custom hands the date back to the user, starting from the last computed one.
        $component->set('invoice.paymentTerms', PaymentTerms::Custom->value);
        $component->set('invoice.due', '2021-06-30');

        self::assertSame('2021-06-30', $component->component()->formValues['due']);
        self::assertDoesNotMatchRegularExpression('/name="invoice\[due\]"\s+readonly/', $component->render()->toString());
    }

    public function testChoosingAClientAppliesItsPaymentTerms(): void
    {
        $client = ClientFactory::createOne(['currencyCode' => 'USD', 'paymentTerms' => PaymentTerms::Net7]);

        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto]
        )->actingAs($this->getUser());

        $component->set('invoice.client', (string) $client->getId());

        self::assertSame(PaymentTerms::Net7->value, $component->component()->formValues['paymentTerms']);
        self::assertSame('2021-01-08', $component->component()->formValues['due']);
    }

    /**
     * @throws MathException
     */
    public function testCreateInvoiceWithMultipleLines(): void
    {
        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');
        $dto->lines->add(new Line()->setPrice(10000)->setQty(1));
        $dto->lines->add(new Line()->setPrice(10000)->setQty(1));

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto]
        )->actingAs($this->getUser());

        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($component->render()->toString()));
    }

    /**
     * @throws MathException
     */
    public function testCreateInvoiceWithTaxRates(): void
    {
        $em = self::getContainer()->get('doctrine')->getManager();

        $tax = new Tax()
            ->setName('VAT')
            ->setRate(20)
            ->setType(Tax::TYPE_INCLUSIVE);

        $em->persist($tax);

        $em->flush();

        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');
        $dto->lines->add(new Line()->setPrice(10000)->setQty(1));

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto]
        )->actingAs($this->getUser());

        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($component->render()->toString()));
    }

    public function testAddingAnInvoiceTaxRendersTheTaxChoiceLabel(): void
    {
        $em = self::getContainer()->get('doctrine')->getManager();
        $em->persist(new Tax()->setName('VAT')->setRate(20)->setType(Tax::TYPE_EXCLUSIVE));
        $em->flush();

        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto]
        )->actingAs($this->getUser());

        $component->call('addCollectionItem', ['name' => 'invoice[invoiceTaxes]']);

        self::assertStringContainsString('VAT', $component->render()->toString());
    }

    /**
     * Tests that contacts are auto-selected when a client is pre-selected.
     * The component's PostMount hook should auto-select all contacts.
     *
     * @throws MathException
     */
    public function testCreateInvoiceWithPreselectedClientAutoSelectsContacts(): void
    {
        $client = ClientFactory::createOne([
            'name' => 'Test Client',
            'currencyCode' => 'USD',
        ]);

        ContactFactory::createOne([
            'firstName' => 'John',
            'lastName' => 'Doe',
            'email' => 'john@example.com',
            'client' => $client,
        ]);

        ContactFactory::createOne([
            'firstName' => 'Jane',
            'lastName' => 'Smith',
            'email' => 'jane@example.com',
            'client' => $client,
        ]);

        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');
        $dto->client = $client;
        $dto->lines->add(new Line()->setPrice(10000)->setQty(1));

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto]
        )->actingAs($this->getUser());

        $rendered = $component->render()
            ->toString();

        // Verify both contacts are displayed
        self::assertStringContainsString('John Doe', $rendered);
        self::assertStringContainsString('Jane Smith', $rendered);

        // Verify checkboxes are checked (contacts are selected by PostMount hook)
        self::assertStringContainsString('checked', $rendered);

        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($this->replaceUuid($rendered)));
    }

    /**
     * Regression test for issue #2347.
     *
     * When editing a Pending invoice (accept transition already applied) and clicking
     * "Save & Send", the component must not throw NotEnabledTransitionException.
     * The workflow guard introduced in CreateInvoice::saveInvoice() skips the
     * accept transition when it is no longer enabled.
     */
    public function testSaveSendDoesNotThrowWhenInvoiceAlreadyPending(): void
    {
        $em = self::getContainer()->get('doctrine')->getManager();

        $client = ClientFactory::createOne([
            'name' => 'Acme Corp',
            'currencyCode' => 'USD',
        ]);

        $contact = ContactFactory::createOne([
            'firstName' => 'Alice',
            'lastName' => 'Smith',
            'email' => 'alice@example.com',
            'client' => $client,
        ]);

        // Build a persisted Pending invoice (accept transition already applied).
        $line = new Line()
            ->setName('Consulting')
            ->setPrice(10000)
            ->setQty(1);

        $invoice = new Invoice();
        $invoice->setStatus(InvoiceStatus::Pending);
        $invoice->setClient($client);
        $invoice->setInvoiceId('INV-TEST-001');
        $invoice->setInvoiceDate(CarbonImmutable::parse('2024-01-15'));
        $invoice->addUser($contact);
        $invoice->addLine($line);

        $em->persist($invoice);
        $em->flush();

        // Verify the accept transition is indeed unavailable for a Pending invoice.
        /** @var WorkflowInterface $stateMachine */
        $stateMachine = self::getContainer()->get('state_machine.invoice');
        self::assertFalse(
            $stateMachine->can($invoice, Graph::TRANSITION_ACCEPT),
            'The accept transition must not be available for a Pending invoice.',
        );

        // Build the DTO from the existing invoice (simulates the edit page load).
        /** @var InvoiceFormManager $formManager */
        $formManager = self::getContainer()->get(InvoiceFormManager::class);
        $dto = $formManager->createDTOFromInvoice($invoice);

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: [
                'dto' => $dto,
                'isEdit' => true,
                'invoice' => $invoice,
            ],
            client: $this->client,
        )->actingAs($this->getUser());

        // Before the fix this threw NotEnabledTransitionException.
        $component->call('saveSend');

        // The invoice status must remain Pending — no re-accept attempted.
        $em = self::getContainer()->get('doctrine')->getManager();
        $refreshedInvoice = $em->find(Invoice::class, $invoice->getId());
        self::assertNotNull($refreshedInvoice);
        self::assertSame(InvoiceStatus::Pending, $refreshedInvoice->getStatus());

        // The action must have produced a redirect (not a 422 / exception page).
        $response = $this->client->getResponse();
        self::assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testSendWithoutRecipientsDoesNotPublishTheInvoice(): void
    {
        $client = ClientFactory::createOne(['name' => 'No Contacts Ltd', 'currencyCode' => 'USD']);

        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');
        $dto->client = $client;
        $dto->lines->add(new Line()->setName('Consulting')->setPrice(10000)->setQty(1));

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto],
            client: $this->client,
        )->actingAs($this->getUser());

        try {
            $component->call('saveSend');
            self::fail('A send with nobody to send to must not save.');
        } catch (UnprocessableEntityHttpException $e) {
            self::assertStringContainsString(self::getContainer()->get('translator')->trans('invoice.users.min', [], 'validators'), $e->getMessage());
        }

        self::assertSame(0, self::getContainer()->get('doctrine')->getRepository(Invoice::class)->count([]));
    }

    /**
     * @see https://github.com/SolidInvoice/SolidInvoice/issues/2959
     */
    public function testChangingTheClientOnEditSavesTheNewClient(): void
    {
        $em = self::getContainer()->get('doctrine')->getManager();

        $oldClient = ClientFactory::createOne(['name' => 'Old Corp', 'currencyCode' => 'USD']);
        $oldContact = ContactFactory::createOne(['email' => 'old@example.com', 'client' => $oldClient]);
        $newClient = ClientFactory::createOne(['name' => 'New Corp', 'currencyCode' => 'USD']);
        ContactFactory::createOne(['email' => 'new@example.com', 'client' => $newClient]);

        $invoice = new Invoice();
        $invoice->setStatus(InvoiceStatus::Draft);
        $invoice->setClient($oldClient);
        $invoice->setInvoiceId('INV-CLIENT-001');
        $invoice->setInvoiceDate(CarbonImmutable::parse('2024-01-15'));
        $invoice->addUser($oldContact);
        $invoice->addLine(new Line()->setName('Consulting')->setPrice(10000)->setQty(1));

        $em->persist($invoice);
        $em->flush();

        /** @var InvoiceFormManager $formManager */
        $formManager = self::getContainer()->get(InvoiceFormManager::class);

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: [
                'dto' => $formManager->createDTOFromInvoice($invoice),
                'isEdit' => true,
                'invoice' => $invoice,
            ],
            client: $this->client,
        )->actingAs($this->getUser());

        $component->set('invoice.client', (string) $newClient->getId());
        $component->call('saveUpdate');

        $em->clear();
        $refreshed = $em->find(Invoice::class, $invoice->getId());

        self::assertNotNull($refreshed);
        self::assertSame('New Corp', $refreshed->getClient()?->getName());
        self::assertSame(['new@example.com'], $refreshed->getUsers()->map(static fn ($c) => $c->getEmail())->getValues());
    }

    /**
     * @see https://github.com/SolidInvoice/SolidInvoice/issues/3198
     */
    public function testChoosingAClientOnABlankFormSelectsItsContacts(): void
    {
        ClientFactory::createOne(['name' => 'Other Corp', 'currencyCode' => 'USD']);
        $client = ClientFactory::createOne(['name' => 'Test Client', 'currencyCode' => 'USD']);
        $contact = ContactFactory::createOne(['email' => 'john@example.com', 'client' => $client]);

        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');
        $dto->lines->add(new Line());

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto],
            client: $this->client,
        )->actingAs($this->getUser());

        // The form already renders on change. A second render from the field itself is sent before the
        // new value is stored, and its response empties the select.
        self::assertStringNotContainsString('live#$render', $component->render()->toString());

        $component->set('invoice.client', (string) $client->getId());

        self::assertSame([(string) $contact->getId()], $component->component()->formValues['users']);
        self::assertCount(1, $component->render()->crawler()->filter('.contacts-list input[checked]'));

        $component->set('invoice.lines.0.name', 'Consulting');
        $component->set('invoice.lines.0.price', '100.00');
        $component->set('invoice.lines.0.qty', '1');
        $component->call('saveDraft');

        $invoices = self::getContainer()->get('doctrine')->getRepository(Invoice::class)->findAll();
        self::assertCount(1, $invoices);
        self::assertSame(['john@example.com'], $invoices[0]->getUsers()->map(static fn ($c) => $c->getEmail())->getValues());
    }

    /**
     * Tests that the component correctly tracks previous client ID.
     * The PostMount hook should set previousClientId when auto-selecting contacts.
     */
    public function testPreviousClientIdIsTracked(): void
    {
        $client = ClientFactory::createOne([
            'name' => 'Test Client',
            'currencyCode' => 'USD',
        ]);

        ContactFactory::createOne([
            'firstName' => 'John',
            'lastName' => 'Doe',
            'email' => 'john@example.com',
            'client' => $client,
        ]);

        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');
        $dto->client = $client;

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto]
        )->actingAs($this->getUser());

        // Render the component
        $component->render();

        // Access the component instance to verify previousClientId is set
        $componentInstance = $component->component();

        self::assertInstanceOf(CreateInvoice::class, $componentInstance);
        self::assertSame((string) $client->getId(), $componentInstance->previousClientId);
    }

    /**
     * A drag in the line editor calls moveLine, and the saved invoice has to come back in the
     * dragged order — not the order the lines were entered in.
     *
     * @throws MathException
     */
    public function testMoveLineReordersTheSavedLines(): void
    {
        $em = self::getContainer()->get('doctrine')->getManager();

        $client = ClientFactory::createOne([
            'name' => 'Reorder Corp',
            'currencyCode' => 'USD',
        ]);

        $contact = ContactFactory::createOne([
            'firstName' => 'Rita',
            'lastName' => 'Ordered',
            'email' => 'rita@example.com',
            'client' => $client,
        ]);

        $invoice = new Invoice();
        $invoice->setStatus(InvoiceStatus::Draft);
        $invoice->setClient($client);
        $invoice->setInvoiceId('INV-REORDER-001');
        $invoice->setInvoiceDate(CarbonImmutable::parse('2024-01-15'));
        $invoice->addUser($contact);

        foreach (['First', 'Second', 'Third'] as $name) {
            $invoice->addLine(new Line()->setName($name)->setPrice(10000)->setQty(1));
        }

        $em->persist($invoice);
        $em->flush();

        /** @var InvoiceFormManager $formManager */
        $formManager = self::getContainer()->get(InvoiceFormManager::class);

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: [
                'dto' => $formManager->createDTOFromInvoice($invoice),
                'isEdit' => true,
                'invoice' => $invoice,
            ],
            client: $this->client,
        )->actingAs($this->getUser());

        // Drag the last line to the top.
        $component->call('moveLine', ['from' => 2, 'to' => 0]);
        $component->call('saveUpdate');

        $em->clear();
        $refreshed = $em->find(Invoice::class, $invoice->getId());

        self::assertNotNull($refreshed);
        self::assertSame(
            ['Third', 'First', 'Second'],
            $refreshed->getLines()
                ->map(static fn (Line $line): string => $line->getName())
                ->toArray(),
        );
        self::assertSame([0, 1, 2], $refreshed->getLines()->map(static fn (Line $line): int => $line->getPosition())->toArray());
    }
}
