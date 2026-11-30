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

namespace SolidInvoice\MailerBundle\Tests\Transport;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidInvoice\CoreBundle\SolidInvoiceCoreBundle;
use SolidInvoice\MailerBundle\Transport\MailkubeApiTransport;
use SolidInvoice\MailerBundle\Transport\MailkubeTransportFactory;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mailer\Exception\IncompleteDsnException;
use Symfony\Component\Mailer\Exception\UnsupportedSchemeException;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mime\Email;
use function json_encode;

final class MailkubeTransportFactoryTest extends TestCase
{
    #[DataProvider('schemes')]
    public function testItSupportsTheMailkubeApiScheme(string $scheme, bool $supported): void
    {
        self::assertSame($supported, new MailkubeTransportFactory()->supports(new Dsn($scheme, 'default', 'mk_test')));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function schemes(): iterable
    {
        yield 'mailkube+api' => ['mailkube+api', true];
        yield 'mailkube' => ['mailkube', false];
        yield 'postmark+api' => ['postmark+api', false];
    }

    public function testItCreatesAMailkubeTransport(): void
    {
        $transport = new MailkubeTransportFactory()->create(new Dsn('mailkube+api', 'default', 'mk_test'));

        self::assertInstanceOf(MailkubeApiTransport::class, $transport);
    }

    public function testTheDsnUserIsTheApiKey(): void
    {
        $response = $this->accepted();

        $this->send(new MailkubeTransportFactory(null, new MockHttpClient($response)));

        self::assertSame(['Authorization: Bearer mk_test'], $response->getRequestOptions()['normalized_headers']['authorization']);
    }

    public function testRequestsNameSolidInvoiceByDefault(): void
    {
        $response = $this->accepted();

        $this->send(new MailkubeTransportFactory(null, new MockHttpClient($response)));

        self::assertStringEndsWith(' solidinvoice/' . SolidInvoiceCoreBundle::VERSION, $this->userAgent($response));
    }

    public function testTheUserAgentSuffixCanBeChanged(): void
    {
        $response = $this->accepted();

        $this->send(new MailkubeTransportFactory(null, new MockHttpClient($response), null, 'acme-billing/2.0'));

        $userAgent = $this->userAgent($response);
        self::assertStringEndsWith(' acme-billing/2.0', $userAgent);
        self::assertStringNotContainsString('solidinvoice/', $userAgent);
    }

    public function testAnEmptySuffixSendsTheSdkTokenAlone(): void
    {
        $response = $this->accepted();

        $this->send(new MailkubeTransportFactory(null, new MockHttpClient($response), null, ''));

        self::assertMatchesRegularExpression('#^mailkube-php/\S+$#', $this->userAgent($response));
    }

    public function testAnApiKeyIsRequired(): void
    {
        $this->expectException(IncompleteDsnException::class);

        new MailkubeTransportFactory()->create(new Dsn('mailkube+api', 'default'));
    }

    public function testAnotherSchemeIsRefused(): void
    {
        $this->expectException(UnsupportedSchemeException::class);

        new MailkubeTransportFactory()->create(new Dsn('mailkube+smtp', 'default', 'mk_test'));
    }

    private function send(MailkubeTransportFactory $factory): void
    {
        $factory->create(new Dsn('mailkube+api', 'default', 'mk_test'))->send(
            new Email()->from('billing@example.com')->to('bob@example.org')->subject('Hi')->text('Hi')
        );
    }

    private function userAgent(MockResponse $response): string
    {
        $headers = $response->getRequestOptions()['normalized_headers']['user-agent'];
        self::assertCount(1, $headers);

        return substr($headers[0], \strlen('User-Agent: '));
    }

    private function accepted(): MockResponse
    {
        return new MockResponse((string) json_encode([
            'id' => '8f1d2c3b-4a5e-6f70-8910-a1b2c3d4e5f6',
            'message_id' => '<8f1d2c3b@msg.mailkube.com>',
        ]));
    }
}
