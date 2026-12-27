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

namespace SolidInvoice\NotificationBundle\Tests\Twig\Components;

use Doctrine\Bundle\DoctrineBundle\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidInvoice\CoreBundle\Test\LiveComponentTest;
use SolidInvoice\NotificationBundle\Entity\TransportSetting;
use SolidInvoice\NotificationBundle\Repository\TransportSettingRepository;
use SolidInvoice\NotificationBundle\Twig\Components\NotificationTransportConfiguration;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Uid\Ulid;

final class NotificationTransportConfigurationTest extends LiveComponentTest
{
    private TransportSettingRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Registry $doctrine */
        $doctrine = self::getContainer()->get('doctrine');
        $this->repository = $doctrine->getRepository(TransportSetting::class);
    }

    public function testRenderExistingIntegration(): void
    {
        $user = $this->getUser();

        // Create an existing integration
        $setting = new TransportSetting();
        $setting->setName('My Test Integration');
        $setting->setTransport('FakeSms');
        $setting->setSettings(['test' => 'value']);
        $setting->setUser($user);
        $setting->setCompany($user->getCompanies()->first());

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->persist($setting);
        $em->flush();

        $component = $this->createLiveComponent(
            name: NotificationTransportConfiguration::class,
            data: [
                'setting' => (string) $setting->getId(),
            ],
            client: $this->client,
        )->actingAs($user);

        // The transport settings are encrypted under the company the request runs as.
        $this->selectCompany($user->getCompanies()->first()->getId());

        $rendered = $component->render()->toString();
        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($this->replaceUuid($rendered)));

        self::assertStringContainsString('My Test Integration', $rendered);
    }

    public function testShowDeleteConfirmation(): void
    {
        $user = $this->getUser();

        $setting = new TransportSetting();
        $setting->setName('To Delete');
        $setting->setTransport('FakeSms');
        $setting->setSettings([]);
        $setting->setUser($user);
        $setting->setCompany($user->getCompanies()->first());

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->persist($setting);
        $em->flush();

        $component = $this->createLiveComponent(
            name: NotificationTransportConfiguration::class,
            data: [
                'setting' => (string) $setting->getId(),
            ],
            client: $this->client,
        )->actingAs($user);

        // The transport settings are encrypted under the company the request runs as.
        $this->selectCompany($user->getCompanies()->first()->getId());

        // Initially, showDeleteConfirmation should be false
        $rendered = $component->render()->toString();
        self::assertStringNotContainsString('Are you sure you want to delete', $rendered);

        // Call showDeleteConfirmation action
        $component = $component->call('showDeleteConfirmation');

        // After calling, the confirmation should appear
        $rendered = $component->render()->toString();
        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($this->replaceUuid($rendered)));
    }

    public function testCancelDelete(): void
    {
        $user = $this->getUser();

        $setting = new TransportSetting();
        $setting->setName('To Cancel Delete');
        $setting->setTransport('FakeSms');
        $setting->setSettings([]);
        $setting->setUser($user);
        $setting->setCompany($user->getCompanies()->first());

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->persist($setting);
        $em->flush();

        $component = $this->createLiveComponent(
            name: NotificationTransportConfiguration::class,
            data: [
                'setting' => (string) $setting->getId(),
            ],
            client: $this->client,
        )->actingAs($user);

        // The transport settings are encrypted under the company the request runs as.
        $this->selectCompany($user->getCompanies()->first()->getId());

        // First show the delete confirmation
        $component = $component->call('showDeleteConfirmation');

        $rendered = $component->render()->toString();
        self::assertStringContainsString('Are you sure you want to delete', $rendered);

        // Now cancel the delete
        $component = $component->call('cancelDelete');

        // After canceling, confirmation should be hidden
        $rendered = $component->render()->toString();
        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($this->replaceUuid($rendered)));
        self::assertStringNotContainsString('Are you sure you want to delete', $rendered);
    }

    public function testConfirmDelete(): void
    {
        $user = $this->getUser();

        $setting = new TransportSetting();
        $setting->setName('To Delete Permanently');
        $setting->setTransport('FakeSms');
        $setting->setSettings([]);
        $setting->setUser($user);
        $setting->setCompany($user->getCompanies()->first());

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->persist($setting);
        $em->flush();

        $settingId = $setting->getId();

        $component = $this->createLiveComponent(
            name: NotificationTransportConfiguration::class,
            data: [
                'setting' => (string) $settingId,
            ],
            client: $this->client,
        )->actingAs($user);

        // The transport settings are encrypted under the company the request runs as.
        $this->selectCompany($user->getCompanies()->first()->getId());

        $component->call('confirmDelete');
        self::assertInstanceOf(Ulid::class, $settingId);

        // Verify the integration was deleted
        $deletedSetting = $this->repository->find($settingId);
        self::assertNull($deletedSetting);
    }

    public function testTheIntegrationOfAnotherUserCannotBeOpened(): void
    {
        $user = $this->getUser();
        $company = $user->getCompanies()->first();
        $colleague = UserFactory::createOne(['companies' => [$company]]);
        $em = self::getContainer()->get('doctrine')->getManager();

        $own = new TransportSetting()->setName('Mine')->setTransport('Slack')->setUser($user);
        $foreign = new TransportSetting()
            ->setName('Colleague channel')
            ->setTransport('Slack')
            ->setSettings(['token' => 'colleague-token'])
            ->setUser($colleague);

        foreach ([$own, $foreign] as $setting) {
            $setting->setCompany($company);
            $em->persist($setting);
        }

        $em->flush();

        $component = $this->createLiveComponent(
            name: NotificationTransportConfiguration::class,
            data: ['setting' => (string) $own->getId()],
            client: $this->client,
        )->actingAs($user);

        $this->selectCompany($company->getId());

        $this->expectException(AccessDeniedException::class);

        $component->set('formData', (string) $foreign->getId());

        // Settings that are not an array leave the stored ones in the form, instead of replacing them.
        $component->set('notification_transport_setting', ['transport' => 'Slack', 'settings' => 'invalid']);

        self::assertStringNotContainsString('colleague-token', $component->render()->toString());
    }

    public function testNotificationTypeMappingsSMS(): void
    {
        $user = $this->getUser();

        $setting = new TransportSetting();
        $setting->setName('SMS Integration');
        $setting->setTransport('FakeSms');
        $setting->setSettings([]);
        $setting->setUser($user);
        $setting->setCompany($user->getCompanies()->first());

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->persist($setting);
        $em->flush();

        $component = $this->createLiveComponent(
            name: NotificationTransportConfiguration::class,
            data: [
                'setting' => (string) $setting->getId(),
            ],
            client: $this->client,
        )->actingAs($user);

        // The transport settings are encrypted under the company the request runs as.
        $this->selectCompany($user->getCompanies()->first()->getId());

        $rendered = $component->render()->toString();
        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($this->replaceUuid($rendered)));
        self::assertStringContainsString('SMS', $rendered);
    }

    public function testNotificationTypeMappingsChat(): void
    {
        $user = $this->getUser();

        $setting = new TransportSetting();
        $setting->setName('Chat Integration');
        $setting->setTransport('Slack');
        $setting->setSettings([]);
        $setting->setUser($user);
        $setting->setCompany($user->getCompanies()->first());

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->persist($setting);
        $em->flush();

        $component = $this->createLiveComponent(
            name: NotificationTransportConfiguration::class,
            data: [
                'setting' => (string) $setting->getId(),
            ],
            client: $this->client,
        )->actingAs($user);

        // The transport settings are encrypted under the company the request runs as.
        $this->selectCompany($user->getCompanies()->first()->getId());

        $rendered = $component->render()->toString();
        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($this->replaceUuid($rendered)));
        self::assertStringContainsString('Chat', $rendered);
    }

    public function testLoadingIntegrationByStringId(): void
    {
        $user = $this->getUser();

        $setting = new TransportSetting();
        $setting->setName('Load By ID Test');
        $setting->setTransport('FakeSms');
        $setting->setSettings(['test' => 'value']);
        $setting->setUser($user);
        $setting->setCompany($user->getCompanies()->first());

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->persist($setting);
        $em->flush();

        // Pass setting ID as string (simulating URL parameter)
        $component = $this->createLiveComponent(
            name: NotificationTransportConfiguration::class,
            data: [
                'setting' => (string) $setting->getId(),
            ],
            client: $this->client,
        )->actingAs($user);

        // The transport settings are encrypted under the company the request runs as.
        $this->selectCompany($user->getCompanies()->first()->getId());

        $rendered = $component->render()->toString();
        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($this->replaceUuid($rendered)));
        self::assertStringContainsString('Load By ID Test', $rendered);
    }

    #[DataProvider('transportTypesProvider')]
    public function testMultipleTransportTypes(string $transportName): void
    {
        $user = $this->getUser();

        $setting = new TransportSetting();
        $setting->setName($transportName . ' Test');
        $setting->setTransport($transportName);
        $setting->setSettings([]);
        $setting->setUser($user);
        $setting->setCompany($user->getCompanies()->first());

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->persist($setting);
        $em->flush();

        $component = $this->createLiveComponent(
            name: NotificationTransportConfiguration::class,
            data: [
                'setting' => (string) $setting->getId(),
            ],
            client: $this->client,
        )->actingAs($user);

        // The transport settings are encrypted under the company the request runs as.
        $this->selectCompany($user->getCompanies()->first()->getId());

        $rendered = $component->render()->toString();
        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($this->replaceUuid($rendered)));
        self::assertStringContainsString($transportName . ' Test', $rendered);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function transportTypesProvider(): iterable
    {
        yield 'FakeSms' => ['FakeSms'];
        yield 'Twilio' => ['Twilio'];
        yield 'Slack' => ['Slack'];
        yield 'FakeChat' => ['FakeChat'];
    }
}
