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

use PHPUnit\Framework\Attributes\TestWith;
use SolidInvoice\ClientBundle\Entity\Contact;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\ClientBundle\Test\Factory\ContactFactory;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\CoreBundle\Test\LiveComponentTest;
use SolidInvoice\InvoiceBundle\Entity\RecurringInvoice;
use SolidInvoice\InvoiceBundle\Enum\PaymentTerms;
use SolidInvoice\InvoiceBundle\Twig\Components\CreateRecurringInvoice;
use SolidInvoice\SaasBundle\Feature\Feature;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;

final class CreateRecurringInvoiceTest extends LiveComponentTest
{
    public function testChoosingAClientAppliesItsPaymentTerms(): void
    {
        $client = ClientFactory::createOne(['currencyCode' => 'USD', 'paymentTerms' => PaymentTerms::Net60]);

        $component = $this->createLiveComponent(
            name: CreateRecurringInvoice::class,
            data: ['invoice' => new RecurringInvoice()->setPaymentTerms(PaymentTerms::Net30)]
        )->actingAs($this->getUser());

        $component->set('recurring_invoice.client', (string) $client->getId());

        self::assertSame(PaymentTerms::Net60->value, $component->component()->formValues['paymentTerms']);

        // Picking terms by hand afterwards sticks: only a client change resets them.
        $component->set('recurring_invoice.paymentTerms', PaymentTerms::Net7->value);

        self::assertSame(PaymentTerms::Net7->value, $component->component()->formValues['paymentTerms']);
    }

    /**
     * @see https://github.com/SolidInvoice/SolidInvoice/issues/3198
     */
    #[TestWith([false])]
    #[TestWith([true])]
    public function testChoosingAClientSelectsItsContacts(bool $isEdit): void
    {
        $client = ClientFactory::createOne(['currencyCode' => 'USD']);
        $contacts = ContactFactory::createMany(2, ['client' => $client]);
        $otherClient = ClientFactory::createOne(['currencyCode' => 'USD']);
        $otherContact = ContactFactory::createOne(['client' => $otherClient]);

        $component = $this->createLiveComponent(
            name: CreateRecurringInvoice::class,
            data: ['invoice' => new RecurringInvoice()->setPaymentTerms(PaymentTerms::Net30), 'isEdit' => $isEdit]
        )->actingAs($this->getUser());

        $component->set('recurring_invoice.client', (string) $client->getId());

        self::assertEqualsCanonicalizing(
            array_map(static fn (Contact $contact): string => (string) $contact->getId(), $contacts),
            $component->component()->formValues['users'],
        );
        self::assertCount(2, $component->render()->crawler()->filter('.contacts-list input[checked]'));

        // Unticking a contact sticks: only a client change selects them again.
        $component->set('recurring_invoice.users', [(string) $contacts[0]->getId()]);

        self::assertSame([(string) $contacts[0]->getId()], $component->component()->formValues['users']);

        $component->call('clearClient');
        $component->set('recurring_invoice.client', (string) $otherClient->getId());

        self::assertSame([(string) $otherContact->getId()], $component->component()->formValues['users']);
    }

    public function testRendersWithoutTheCustomFieldsFeature(): void
    {
        $featureGate = $this->createStub(FeatureGate::class);
        $featureGate->method('isEnabled')->willReturnCallback(static fn (string $feature): bool => $feature !== Feature::CustomFields->value);

        // The gate is already in use by now, and can only be replaced on a new kernel.
        self::ensureKernelShutdown();
        self::getContainer()->set(FeatureGate::class, $featureGate);
        self::getContainer()->get(CompanySelector::class)->switchCompany($this->company->getId());
        $this->ensureSessionIsSet();

        $component = $this->createLiveComponent(
            name: CreateRecurringInvoice::class,
            data: ['invoice' => new RecurringInvoice()->setPaymentTerms(PaymentTerms::Net30)]
        )->actingAs($this->getUser());

        self::assertStringNotContainsString('customFields', $component->render()->toString());
    }
}
