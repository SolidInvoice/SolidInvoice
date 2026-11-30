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

namespace SolidInvoice\MailerBundle\Tests\Functional;

use const JSON_THROW_ON_ERROR;
use SolidInvoice\CoreBundle\SolidInvoiceCoreBundle;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\MailerBundle\Factory\MailerConfigFactory;
use SolidInvoice\MailerBundle\Transport\MailkubeTransportFactory;
use SolidInvoice\SettingsBundle\SystemConfig;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use function base64_encode;
use function json_decode;
use function json_encode;

final class SendThroughMailkubeTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testACompanyMailReachesTheMailkubeApi(): void
    {
        $container = self::getContainer();

        $config = $container->get(SystemConfig::class);
        $config->set('email/from_address', 'billing@example.com');
        $config->set('email/from_name', 'Acme');
        $config->set(MailerConfigFactory::CONFIG_KEY, '{"provider": "Mailkube", "config": {"key": "mk_test"}}');

        $response = new MockResponse((string) json_encode([
            'id' => '8f1d2c3b-4a5e-6f70-8910-a1b2c3d4e5f6',
            'message_id' => '<8f1d2c3b@msg.mailkube.com>',
        ]));
        $client = new MockHttpClient($response);
        $container->set(MailkubeTransportFactory::class, new MailkubeTransportFactory($container->get(EventDispatcherInterface::class), $client));

        $pdf = "%PDF-1.7\n";
        $container->get(MailerInterface::class)->send(
            new Email()
                ->to('client@example.org')
                ->subject('Invoice INV-1')
                ->html('<p>Your invoice</p>')
                ->attach($pdf, 'INV-1.pdf', 'application/pdf')
        );

        self::assertSame(1, $client->getRequestsCount());
        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame('https://api.mailkube.com/mta/v1/emails', $response->getRequestUrl());
        self::assertSame(['Authorization: Bearer mk_test'], $response->getRequestOptions()['normalized_headers']['authorization']);

        $body = $response->getRequestOptions()['body'];
        self::assertIsString($body);
        $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertSame('"Acme" <billing@example.com>', $payload['from']);
        self::assertSame(['client@example.org'], $payload['to']);
        self::assertSame([
            ['filename' => 'INV-1.pdf', 'content' => base64_encode($pdf), 'content_type' => 'application/pdf'],
        ], $payload['attachments']);
    }

    public function testTheDefaultUserAgentSuffixNamesThisVersion(): void
    {
        self::assertSame(
            'solidinvoice/' . SolidInvoiceCoreBundle::VERSION,
            self::getContainer()->getParameter('env(SOLIDINVOICE_MAILKUBE_USER_AGENT)'),
        );
    }
}
