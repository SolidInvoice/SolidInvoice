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

namespace SolidInvoice\UserBundle\Tests\Twig\Components;

use PHPUnit\Framework\Attributes\CoversClass;
use SolidInvoice\CoreBundle\Test\LiveComponentTest;
use SolidInvoice\NotificationBundle\Entity\TransportSetting;
use SolidInvoice\NotificationBundle\Entity\UserNotification as UserNotificationEntity;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Form\Type\NotificationSettingType;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use SolidInvoice\UserBundle\Twig\Components\UserNotification;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

#[CoversClass(UserNotification::class)]
#[CoversClass(NotificationSettingType::class)]
final class UserNotificationTransportsTest extends LiveComponentTest
{
    private const string EVENT = 'payment_made';

    public function testOnlyTheUsersOwnTransportsAreListed(): void
    {
        $user = $this->getUser();
        // The same name for both: names are only unique per user.
        $own = $this->createTransport($user, 'Alerts');
        $sameName = $this->createTransport($this->createColleague(), 'Alerts');
        $foreign = $this->createTransport($this->createColleague(), 'Colleague channel');

        $rendered = $this->component($user)->render()->toString();

        self::assertStringContainsString($own->getId()->toString(), $rendered);
        self::assertStringNotContainsString($sameName->getId()->toString(), $rendered);
        self::assertStringNotContainsString($foreign->getId()->toString(), $rendered);
        self::assertStringNotContainsString('Colleague channel', $rendered);
    }

    public function testTheUsersOwnTransportIsSaved(): void
    {
        $user = $this->getUser();
        $own = $this->createTransport($user, 'Alerts');

        $this->save($user, $own);

        self::assertSame([$own->getId()->toString()], $this->savedTransports($user));
    }

    public function testTheTransportOfAnotherUserIsNotSaved(): void
    {
        $user = $this->getUser();
        $foreign = $this->createTransport($this->createColleague(), 'Colleague channel');

        try {
            $this->save($user, $foreign);
            $rejected = false;
        } catch (UnprocessableEntityHttpException) {
            $rejected = true;
        }

        self::assertSame([], $this->savedTransports($user));
        self::assertTrue($rejected);
    }

    private function createColleague(): User
    {
        return UserFactory::createOne(['companies' => [$this->company]]);
    }

    private function createTransport(User $user, string $name): TransportSetting
    {
        $transport = new TransportSetting()
            ->setName($name)
            ->setTransport('Slack')
            ->setSettings([])
            ->setUser($user);
        $transport->setCompany($this->company);

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->persist($transport);
        $em->flush();

        return $transport;
    }

    private function component(User $user): TestLiveComponent
    {
        $component = $this->createLiveComponent(name: UserNotification::class, client: $this->client)->actingAs($user);
        $this->selectCompany($this->company->getId());

        return $component;
    }

    private function save(User $user, TransportSetting $transport): void
    {
        $this->component($user)->submitForm([
            'notification' => [
                self::EVENT => ['event' => self::EVENT, 'transports' => [$transport->getId()->toString()]],
            ],
        ], 'save');
    }

    /**
     * @return list<string>
     */
    private function savedTransports(User $user): array
    {
        $em = self::getContainer()->get('doctrine')->getManager();
        $em->clear();

        $transports = [];

        foreach ($em->getRepository(UserNotificationEntity::class)->findBy(['user' => $user->getId()]) as $notification) {
            foreach ($notification->getTransports() as $transport) {
                $transports[] = $transport->getId()->toString();
            }
        }

        return $transports;
    }
}
