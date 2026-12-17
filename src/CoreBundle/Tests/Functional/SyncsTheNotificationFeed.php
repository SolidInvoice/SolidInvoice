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

use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use SolidInvoice\CoreBundle\SolidInvoiceCoreBundle;
use SolidInvoice\CoreBundle\Test\Factory\CompanyFactory;
use SolidInvoice\CoreBundle\Tests\Licensing\TestLicenseKeys;
use SolidWorx\Platform\NotificationBundle\Command\SyncNotificationsCommand;
use SolidWorx\Platform\NotificationBundle\Entity\Notification;
use SolidWorx\Platform\NotificationBundle\Remote\FeedSynchronizer;
use SolidWorx\Platform\PlatformBundle\Console\IO;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Uid\Ulid;
use function json_decode;

/**
 * For a KernelTestCase using EnsureApplicationInstalled. Runs platform:notifications:sync against a mocked, signed feed. The synchronizer is the test one from
 * config/services_test.php: enabled, but with this app mode's real facts and filters.
 */
trait SyncsTheNotificationFeed
{
    public function testSyncSendsAnonymousFactsAndStoresTheFeed(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $this->company->setCountry('za');
        $em->flush();
        $beta = CompanyFactory::createOne(['name' => 'Beta GmbH', 'country' => 'DE']);
        $foreignTenant = new Ulid();

        /** @var array<string, mixed>|null $sent */
        $sent = null;
        $http = self::getContainer()->get('test.notification.http_client');
        self::assertInstanceOf(MockHttpClient::class, $http);
        $http->setResponseFactory(static function (string $_method, string $_url, array $options) use (&$sent, $beta, $foreignTenant): MockResponse {
            $sent = json_decode($options['body'], true, flags: JSON_THROW_ON_ERROR);

            return new MockResponse(TestLicenseKeys::sign([
                'app' => $sent['app_id'],
                'ins' => $sent['install_id'],
                'iat' => Carbon::now()->getTimestamp(),
                'notifications' => [
                    self::entry('n_everyone', null),
                    self::entry('n_beta', [(string) $beta->getId(), (string) $foreignTenant]),
                ],
                'revoked' => [],
                'latest_version' => '99.0.0',
                'latest_version_url' => 'https://solidworx.co/releases/99.0.0',
            ]));
        });

        $synchronizer = self::getContainer()->get('test.notification.feed_synchronizer');
        self::assertInstanceOf(FeedSynchronizer::class, $synchronizer);
        $command = new SyncNotificationsCommand($synchronizer);
        $input = new ArrayInput([]);
        $output = new BufferedOutput();
        $command->setIo(new IO($input, $output));
        self::assertSame(0, $command->run($input, $output));
        self::assertStringContainsString('Upserted', $output->fetch());

        self::assertIsArray($sent);
        self::assertSame('solidinvoice', $sent['app_id']);
        self::assertNotSame('', $sent['install_id']);
        self::assertSame(SolidInvoiceCoreBundle::VERSION, $sent['facts']['app_version']);
        self::assertSame(static::appMode(), $sent['facts']['app_mode']);
        self::assertMatchesRegularExpression('/^\d+$/', $sent['facts']['installed_at']);

        $tenants = [];
        foreach ($sent['tenants'] as $tenant) {
            $tenants[$tenant['tenant_id']] = $tenant['facts'];
        }
        self::assertSame(['country' => 'ZA'], $tenants[(string) $this->company->getId()]);
        self::assertSame(['country' => 'DE'], $tenants[(string) $beta->getId()]);

        $em->clear();
        $rows = $em->getRepository(Notification::class)->findAll();
        $stored = [];
        foreach ($rows as $row) {
            $stored[] = [$row->getRemoteId(), $row->getTenantId()?->toString()];
        }

        self::assertContains(['n_everyone', null], $stored);
        self::assertContains(['n_beta', (string) $beta->getId()], $stored);
        self::assertNotContains(['n_beta', (string) $foreignTenant], $stored, 'A tenant of another install is dropped.');
        self::assertSame(static::releaseNoticeShown(), \in_array(['release:latest', null], $stored, true));
    }

    abstract protected static function appMode(): string;

    abstract protected static function releaseNoticeShown(): bool;

    /**
     * @param list<string>|null $tenantIds
     *
     * @return array<string, mixed>
     */
    private static function entry(string $id, ?array $tenantIds): array
    {
        return [
            'id' => $id,
            'level' => 'notice',
            'audience' => 'all',
            'tenant_ids' => $tenantIds,
            'kind' => 'news',
            'title' => 'Title of ' . $id,
            'body' => 'Read [more](https://solidworx.co/blog).',
            'published_at' => Carbon::now()->subMinutes(1)->getTimestamp(),
            'expires_at' => null,
        ];
    }
}
