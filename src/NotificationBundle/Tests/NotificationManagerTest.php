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

namespace SolidInvoice\NotificationBundle\Tests;

use Hamcrest\Core\IsEqual;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery as M;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\CoreBundle\Repository\CompanyRepository;
use SolidInvoice\CoreBundle\Test\Traits\FakerTestTrait;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\NotificationBundle\Attribute\AsNotification;
use SolidInvoice\NotificationBundle\Configurator\ConfiguratorInterface;
use SolidInvoice\NotificationBundle\Entity\TransportSetting;
use SolidInvoice\NotificationBundle\Entity\UserNotification;
use SolidInvoice\NotificationBundle\Exception\InvalidNotificationMessageException;
use SolidInvoice\NotificationBundle\Notification\NotificationManager;
use SolidInvoice\NotificationBundle\Notification\NotificationMessage;
use SolidInvoice\NotificationBundle\Test\Factory\UserNotificationFactory;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Notifier\Exception\TransportExceptionInterface;
use Symfony\Component\Notifier\NotifierInterface;
use Symfony\Component\Notifier\Recipient\Recipient;
use Symfony\Component\Notifier\Transport\Dsn;
use Twig\Environment;

#[CoversClass(NotificationManager::class)]
final class NotificationManagerTest extends KernelTestCase
{
    use EnsureApplicationInstalled;
    use FakerTestTrait;
    use MockeryPHPUnitIntegration;

    private NotificationManager $notificationManager;

    private NotifierInterface | M\MockInterface $notifier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->notifier = M::mock(NotifierInterface::class);

        $this->notificationManager = new NotificationManager(
            $this->notifier,
            self::getContainer()->get('doctrine')->getRepository(UserNotification::class),
            new ServiceLocator([]),
            new NullLogger(),
            new RequestStack(),
            self::getContainer()->get('translator'),
            self::getContainer()->get(CompanySelector::class),
            self::getContainer()->get(CompanyRepository::class),
            true,
        );
    }

    public function testMessageWithoutAttribute(): void
    {
        $class = new class() extends NotificationMessage {
            public function getTextContent(Environment $twig): string
            {
                return '';
            }
        };

        $this->expectException(InvalidNotificationMessageException::class);
        $this->expectExceptionMessageIsOrContains('The notification message "' . $class::class . '" must have the ' . AsNotification::class . ' set.');

        $this->notificationManager->sendNotification($class);
    }

    public function testSendEmailNotification(): void
    {
        $class = new #[AsNotification(name: 'test_event')] class extends NotificationMessage {
            public function getTextContent(Environment $twig): string
            {
                return '';
            }
        };

        $email = $this->getFaker()->email();

        $user = new User()
            ->setEmail($email)
            ->setPassword('password')
            ->setEnabled(true)
            ->setVerified(true);

        $userNotification = new UserNotification()
            ->setEvent('test_event')
            ->setEmail(true)
            ->setUser($user);

        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        $em->persist($userNotification);
        $em->persist($user);
        $em->flush();

        $this->notifier
            ->expects('send')
            ->with($class, IsEqual::equalTo(new Recipient($email, '')))
            ->once();

        $this->notificationManager->sendNotification($class);
        self::assertSame(['email'], $class->getChannels(new Recipient($email, '')));
    }

    public function testSendNotificationWithNoUsers(): void
    {
        $class = new #[AsNotification(name: 'test_event')] class extends NotificationMessage {
            public function getTextContent(Environment $twig): string
            {
                return '';
            }
        };

        $email = $this->getFaker()->email();

        $this->notifier
            ->expects('send')
            ->never();

        $this->notificationManager->sendNotification($class);
        self::assertSame([], $class->getChannels(new Recipient($email, '')));
    }

    public function testSendWithNoTransports(): void
    {
        $class = new #[AsNotification(name: 'test_event')] class extends NotificationMessage {
            public function getTextContent(Environment $twig): string
            {
                return '';
            }
        };

        $email = $this->getFaker()->email();

        $user = new User()
            ->setEmail($email)
            ->setPassword('password')
            ->setEnabled(true)
            ->setVerified(true);

        $userNotification = new UserNotification()
            ->setEvent('test_event')
            ->setEmail(false)
            ->setUser($user);

        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        $em->persist($userNotification);
        $em->persist($user);
        $em->flush();

        $this->notifier
            ->expects('send')
            ->never();

        $this->notificationManager->sendNotification($class);
    }

    public function testCompanyUserWithoutPreferenceGetsEmailByDefault(): void
    {
        $class = new #[AsNotification(name: 'test_event')] class extends NotificationMessage {
            public function getTextContent(Environment $twig): string
            {
                return '';
            }
        };

        $email = $this->getFaker()->email();

        $user = new User()
            ->setEmail($email)
            ->setPassword('password')
            ->setEnabled(true)
            ->setVerified(true)
            ->addCompany($this->company);

        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        $em->persist($user);
        $em->flush();
        $em->clear();

        $this->notifier
            ->expects('send')
            ->with($class, IsEqual::equalTo(new Recipient($email, '')))
            ->once();

        $this->notificationManager->sendNotification($class);
        self::assertSame(['email'], $class->getChannels(new Recipient($email, '')));
    }

    public function testCompanyUserWhoTurnedNotificationOffIsSkipped(): void
    {
        $class = new #[AsNotification(name: 'test_event')] class extends NotificationMessage {
            public function getTextContent(Environment $twig): string
            {
                return '';
            }
        };

        $user = new User()
            ->setEmail($this->getFaker()->email())
            ->setPassword('password')
            ->setEnabled(true)
            ->setVerified(true)
            ->addCompany($this->company);

        $userNotification = new UserNotification()
            ->setEvent('test_event')
            ->setEmail(false)
            ->setUser($user);

        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        $em->persist($user);
        $em->persist($userNotification);
        $em->flush();
        $em->clear();

        $this->notifier
            ->expects('send')
            ->never();

        $this->notificationManager->sendNotification($class);
    }

    public function testSendTransportNotification(): void
    {
        $class = new #[AsNotification(name: 'test_event')] class extends NotificationMessage {
            public function getTextContent(Environment $twig): string
            {
                return '';
            }
        };

        $email = $this->getFaker()->email();

        $user = new User()
            ->setEmail($email)
            ->setPassword('password')
            ->setEnabled(true)
            ->setVerified(true);

        $transportSetting = new TransportSetting()
            ->setName('Test Foo')
            ->setTransport('FooBar')
            ->setUser($user);

        $userNotification = new UserNotification()
            ->setEvent('test_event')
            ->setEmail(false)
            ->setUser($user)
            ->addTransport($transportSetting);

        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        $em->persist($user);
        $em->persist($transportSetting);
        $em->persist($userNotification);
        $em->flush();

        $this->notifier
            ->expects('send')
            ->with($class, IsEqual::equalTo(new Recipient($email, '')))
            ->once();

        $configurator = M::mock(ConfiguratorInterface::class);
        $configurator
            ->expects('getType')
            ->once()
            ->andReturn('chatter');

        $notificationManager = new NotificationManager(
            $this->notifier,
            self::getContainer()->get('doctrine')->getRepository(UserNotification::class),
            new ServiceLocator(['FooBar' => static fn () => $configurator]),
            new NullLogger(),
            new RequestStack(),
            self::getContainer()->get('translator'),
            self::getContainer()->get(CompanySelector::class),
            self::getContainer()->get(CompanyRepository::class),
            true,
        );

        $notificationManager->sendNotification($class);
        self::assertSame(['chat/' . $transportSetting->getId()->toString()], $class->getChannels(new Recipient($email, '')));
    }

    public function testTheTransportOfAnotherUserIsNotUsed(): void
    {
        $class = new #[AsNotification(name: 'test_event')] class extends NotificationMessage {
            public function getTextContent(Environment $twig): string
            {
                return '';
            }
        };

        $user = UserFactory::createOne(['companies' => [$this->company], 'enabled' => true, 'verified' => true]);
        $colleague = UserFactory::createOne(['companies' => [$this->company], 'enabled' => false]);

        $foreignTransport = new TransportSetting()
            ->setName('Colleague channel')
            ->setTransport('FooBar')
            ->setUser($colleague);

        $userNotification = new UserNotification()
            ->setEvent('test_event')
            ->setEmail(true)
            ->setUser($user)
            ->addTransport($foreignTransport);

        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        $em->persist($foreignTransport);
        $em->persist($userNotification);
        $em->flush();

        $this->notifier->expects('send')->once();

        $configurator = $this->createStub(ConfiguratorInterface::class);

        $notificationManager = new NotificationManager(
            $this->notifier,
            self::getContainer()->get('doctrine')->getRepository(UserNotification::class),
            new ServiceLocator(['FooBar' => static fn () => $configurator]),
            new NullLogger(),
            new RequestStack(),
            self::getContainer()->get('translator'),
            self::getContainer()->get(CompanySelector::class),
            self::getContainer()->get(CompanyRepository::class),
            true,
        );

        $notificationManager->sendNotification($class);

        self::assertSame(['email'], $class->getChannels(new Recipient($user->getEmail(), '')));
    }

    public function testSendTransportNotificationWithMultipleUsers(): void
    {
        $class = new #[AsNotification(name: 'test_event')] class extends NotificationMessage {
            public function getTextContent(Environment $twig): string
            {
                return '';
            }
        };

        $email1 = $this->getFaker()->email();
        $email2 = $this->getFaker()->email();

        $user1 = new User()
            ->setEmail($email1)
            ->setPassword('password')
            ->setEnabled(true)
            ->setVerified(true);
        $user2 = new User()
            ->setEmail($email2)
            ->setPassword('password')
            ->setEnabled(true)
            ->setVerified(true);

        $transportSetting1 = new TransportSetting()
            ->setName('Test Foo')
            ->setTransport('FooBar')
            ->setUser($user1);
        $transportSetting2 = new TransportSetting()
            ->setName('Test Foo')
            ->setTransport('FooBar')
            ->setUser($user2);

        $userNotification1 = new UserNotification()
            ->setEvent('test_event')
            ->setEmail(false)
            ->setUser($user1)
            ->addTransport($transportSetting1);
        $userNotification2 = new UserNotification()
            ->setEvent('test_event')
            ->setEmail(false)
            ->setUser($user2)
            ->addTransport($transportSetting2);

        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        $em->persist($user1);
        $em->persist($user2);
        $em->persist($transportSetting1);
        $em->persist($transportSetting2);
        $em->persist($userNotification1);
        $em->persist($userNotification2);
        $em->flush();

        $this->notifier
            ->expects('send')
            ->with($class, IsEqual::equalTo(new Recipient($email1, '')))
            ->once();

        $this->notifier
            ->expects('send')
            ->with($class, IsEqual::equalTo(new Recipient($email2, '')))
            ->once();

        $configurator = M::mock(ConfiguratorInterface::class);
        $configurator
            ->expects('getType')
            ->twice()
            ->andReturn('chatter');

        $notificationManager = new NotificationManager(
            $this->notifier,
            self::getContainer()->get('doctrine')->getRepository(UserNotification::class),
            new ServiceLocator(['FooBar' => static fn () => $configurator]),
            new NullLogger(),
            new RequestStack(),
            self::getContainer()->get('translator'),
            self::getContainer()->get(CompanySelector::class),
            self::getContainer()->get(CompanyRepository::class),
            true,
        );

        $notificationManager->sendNotification($class);
        self::assertSame(['chat/' . $transportSetting2->getId()->toString()], $class->getChannels(new Recipient($email2, '')));
    }

    public function testSendMultipleTransportNotification(): void
    {
        $class = new #[AsNotification(name: 'test_event')] class extends NotificationMessage {
            public function getTextContent(Environment $twig): string
            {
                return '';
            }
        };

        $email = $this->getFaker()->email();

        $user = new User()
            ->setEmail($email)
            ->setPassword('password')
            ->setEnabled(true)
            ->setVerified(true);

        $transportSetting = new TransportSetting()
            ->setName('Test Foo')
            ->setTransport('FooBar')
            ->setUser($user)
        ;

        $transportSetting2 = new TransportSetting()
            ->setName('Test Foos')
            ->setTransport('FooBars')
            ->setUser($user)
        ;

        $userNotification = new UserNotification()
            ->setEvent('test_event')
            ->setEmail(true)
            ->setUser($user)
            ->addTransport($transportSetting)
            ->addTransport($transportSetting2)
        ;

        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        $em->persist($user);
        $em->persist($transportSetting);
        $em->persist($transportSetting2);
        $em->persist($userNotification);
        $em->flush();

        $this->notifier
            ->expects('send')
            ->with($class, IsEqual::equalTo(new Recipient($email, '')))
            ->once();

        $configurator = new class() implements ConfiguratorInterface {
            public static function getName(): string
            {
                return 'Test Foo';
            }

            public static function getType(): string
            {
                return 'chatter';
            }

            public function getForm(): string
            {
                return '';
            }

            public function configure(array $config): Dsn
            {
                return new Dsn('');
            }
        };

        $configurator2 = new class() implements ConfiguratorInterface {
            public static function getName(): string
            {
                return 'Test Foo';
            }

            public static function getType(): string
            {
                return 'texter';
            }

            public function getForm(): string
            {
                return '';
            }

            public function configure(array $config): Dsn
            {
                return new Dsn('');
            }
        };

        $notificationManager = new NotificationManager(
            $this->notifier,
            self::getContainer()->get('doctrine')->getRepository(UserNotification::class),
            new ServiceLocator(['FooBar' => static fn () => $configurator, 'FooBars' => static fn () => $configurator2]),
            new NullLogger(),
            new RequestStack(),
            self::getContainer()->get('translator'),
            self::getContainer()->get(CompanySelector::class),
            self::getContainer()->get(CompanyRepository::class),
            true,
        );

        $notificationManager->sendNotification($class);
        self::assertSame(
            [
                'email',
                'chat/' . $transportSetting->getId()->toString(),
                'sms/' . $transportSetting2->getId()->toString(),
            ],
            $class->getChannels(
                new Recipient($email, '')
            )
        );
    }

    public function testSendNotificationLogsAndFlagsFailureWhenTransportThrows(): void
    {
        $class = new #[AsNotification(name: 'test_event')] class extends NotificationMessage {
            public function getTextContent(Environment $twig): string
            {
                return '';
            }
        };

        $email = $this->getFaker()->email();

        $user = UserFactory::createOne([
            'email' => $email,
            'password' => 'password',
            'companies' => [$this->company],
        ]);

        $userNotification = UserNotificationFactory::createOne([
            'event' => 'test_event',
            'email' => true,
            'user' => $user,
            'company' => $this->company,
        ]);

        $transportException = new class('Boom') extends RuntimeException implements TransportExceptionInterface {
            public function getDebug(): string
            {
                return '';
            }
        };

        $this->notifier
            ->expects('send')
            ->with($class, IsEqual::equalTo(new Recipient($email, '')))
            ->once()
            ->andThrow($transportException);

        $logger = M::mock(LoggerInterface::class);
        $logger
            ->expects('error')
            ->once()
            ->with(
                'Failed to send notification: Boom',
                IsEqual::equalTo(['exception' => $transportException, 'event' => 'test_event']),
            );

        $session = new Session(new MockArraySessionStorage());
        $request = Request::create('/');
        $request->setSession($session);

        $requestStack = new RequestStack([$request]);

        $notificationManager = new NotificationManager(
            $this->notifier,
            self::getContainer()->get('doctrine')->getRepository(UserNotification::class),
            new ServiceLocator([]),
            $logger,
            $requestStack,
            self::getContainer()->get('translator'),
            self::getContainer()->get(CompanySelector::class),
            self::getContainer()->get(CompanyRepository::class),
            true,
        );

        $notificationManager->sendNotification($class);

        self::assertSame(['notification.send_failed'], $session->getFlashBag()->get('error'));
    }

    public function testNothingIsSentWithoutACompany(): void
    {
        $class = new #[AsNotification(name: 'test_event')] class extends NotificationMessage {
            public function getTextContent(Environment $twig): string
            {
                return '';
            }
        };

        $user = new User()
            ->setEmail($this->getFaker()->email())
            ->setPassword('password')
            ->setEnabled(true)
            ->setVerified(true)
            ->addCompany($this->company);

        $userNotification = new UserNotification()
            ->setEvent('test_event')
            ->setEmail(true)
            ->setUser($user);

        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        $em->persist($user);
        $em->persist($userNotification);
        $em->flush();
        $em->clear();

        // With no company selected the company filter is off, so preferences would be read across tenants.
        self::getContainer()->get(CompanySelector::class)->reset();

        $this->notifier
            ->expects('send')
            ->never();

        $this->notificationManager->sendNotification($class);
    }

    public function testDisabledUserIsSkipped(): void
    {
        $this->assertCompanyUserIsSkipped(static fn (User $user): User => $user->setEnabled(false));
    }

    public function testUserWithUnverifiedEmailIsSkipped(): void
    {
        $this->assertCompanyUserIsSkipped(static fn (User $user): User => $user->setVerified(false));
    }

    public function testDisabledCompanySendsNothing(): void
    {
        $this->assertCompanyUserIsSkipped(function (User $user): User {
            $this->company->disable();

            return $user;
        });
    }

    public function testUnverifiedUserIsNotifiedWhenEmailVerificationIsOff(): void
    {
        $class = new #[AsNotification(name: 'test_event')] class extends NotificationMessage {
            public function getTextContent(Environment $twig): string
            {
                return '';
            }
        };

        $email = $this->getFaker()->email();

        $user = new User()
            ->setEmail($email)
            ->setPassword('password')
            ->setEnabled(true)
            ->setVerified(false)
            ->addCompany($this->company);

        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        $em->persist($user);
        $em->flush();
        $em->clear();

        $this->notifier
            ->expects('send')
            ->with($class, IsEqual::equalTo(new Recipient($email, '')))
            ->once();

        $notificationManager = new NotificationManager(
            $this->notifier,
            self::getContainer()->get('doctrine')->getRepository(UserNotification::class),
            new ServiceLocator([]),
            new NullLogger(),
            new RequestStack(),
            self::getContainer()->get('translator'),
            self::getContainer()->get(CompanySelector::class),
            self::getContainer()->get(CompanyRepository::class),
            false,
        );

        $notificationManager->sendNotification($class);
    }

    /**
     * Saves a company user who also has an explicit email preference, then expects nothing to be sent.
     *
     * @param callable(User): User $configure
     */
    private function assertCompanyUserIsSkipped(callable $configure): void
    {
        $class = new #[AsNotification(name: 'test_event')] class extends NotificationMessage {
            public function getTextContent(Environment $twig): string
            {
                return '';
            }
        };

        $user = $configure(
            new User()
                ->setEmail($this->getFaker()->email())
                ->setPassword('password')
                ->setEnabled(true)
                ->setVerified(true)
                ->addCompany($this->company)
        );

        $userNotification = new UserNotification()
            ->setEvent('test_event')
            ->setEmail(true)
            ->setUser($user);

        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        $em->persist($user);
        $em->persist($userNotification);
        $em->flush();
        $em->clear();

        $this->notifier
            ->expects('send')
            ->never();

        $this->notificationManager->sendNotification($class);
    }
}
