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

use const JSON_THROW_ON_ERROR;
use Carbon\CarbonImmutable;
use Mailkube\Client;
use Mailkube\Exception\ConnectionException;
use Mailkube\Exception\InvalidRequestException;
use PHPUnit\Framework\TestCase;
use SolidInvoice\MailerBundle\Transport\MailkubeApiTransport;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\FailoverTransport;
use Symfony\Component\Mailer\Transport\NullTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Exception\RuntimeException as MimeRuntimeException;
use Symfony\Component\Mime\Header\Headers;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\TextPart;
use Symfony\Component\Mime\RawMessage;
use function array_keys;
use function base64_encode;
use function fopen;
use function fwrite;
use function json_decode;
use function json_encode;

final class MailkubeApiTransportTest extends TestCase
{
    private const string MESSAGE_ID = '<8f1d2c3b@msg.mailkube.com>';

    public function testItSendsTheMessageFields(): void
    {
        $response = $this->accepted();

        $this->transport($response)->send(
            new Email()
                ->from(new Address('billing@example.com', 'Acme'))
                ->to('bob@example.org')
                ->subject('Invoice INV-1')
                ->html('<p>Your invoice</p>')
                ->text('Your invoice')
        );

        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame('https://api.mailkube.com/mta/v1/emails', $response->getRequestUrl());
        self::assertSame([
            'from' => '"Acme" <billing@example.com>',
            'to' => ['bob@example.org'],
            'subject' => 'Invoice INV-1',
            'html' => '<p>Your invoice</p>',
            'text' => 'Your invoice',
        ], $this->payload($response));
    }

    public function testCcAndBccAreSentApartFromTo(): void
    {
        $response = $this->accepted();

        $this->transport($response)->send(
            $this->email()
                ->cc('carol@example.org')
                ->bcc('dave@example.org')
                ->replyTo('ana@example.com')
        );

        $payload = $this->payload($response);
        self::assertSame(['bob@example.org'], $payload['to']);
        self::assertSame(['carol@example.org'], $payload['cc']);
        self::assertSame(['dave@example.org'], $payload['bcc']);
        self::assertSame(['ana@example.com'], $payload['reply_to']);
    }

    public function testAnExplicitEnvelopeDoesNotRepeatCcOrBccInTo(): void
    {
        $response = $this->accepted();

        $this->transport($response)->send(
            $this->email()->cc('carol@example.org')->bcc('dave@example.org'),
            new Envelope(new Address('billing@example.com'), [
                new Address('bob@example.org'),
                new Address('carol@example.org'),
                new Address('dave@example.org'),
            ]),
        );

        self::assertSame(['bob@example.org'], $this->payload($response)['to']);
    }

    public function testARecipientWhoIsAlsoBccStaysInTo(): void
    {
        $response = $this->accepted();

        $this->transport($response)->send(
            new Email()
                ->from('billing@example.com')
                ->to(new Address('me@example.com', 'Me'))
                ->addBcc('me@example.com')
                ->text('A copy for me')
        );

        $payload = $this->payload($response);
        self::assertSame(['"Me" <me@example.com>'], $payload['to']);
        self::assertSame(['me@example.com'], $payload['bcc']);
    }

    public function testARecipientWhoIsAlsoBccStaysInToWithAnExplicitEnvelope(): void
    {
        $response = $this->accepted();

        $this->transport($response)->send(
            new Email()
                ->from('billing@example.com')
                ->to(new Address('me@example.com', 'Me'))
                ->addBcc('me@example.com')
                ->text('A copy for me'),
            new Envelope(new Address('billing@example.com'), [new Address('me@example.com')]),
        );

        $payload = $this->payload($response);
        self::assertSame(['"Me" <me@example.com>'], $payload['to']);
        self::assertSame(['me@example.com'], $payload['bcc']);
    }

    public function testAttachmentsAreSentAsTheirDecodedBytes(): void
    {
        $response = $this->accepted();
        $pdf = "%PDF-1.7\n\x00\xff";

        $this->transport($response)->send($this->email()->attach($pdf, 'INV-1.pdf', 'application/pdf'));

        self::assertSame([
            ['filename' => 'INV-1.pdf', 'content' => base64_encode($pdf), 'content_type' => 'application/pdf'],
        ], $this->payload($response)['attachments']);
    }

    public function testANamelessAttachmentIsSentAsAttachment(): void
    {
        $response = $this->accepted();

        $this->transport($response)->send($this->email()->attach('bytes'));

        self::assertSame('attachment', $this->payload($response)['attachments'][0]['filename']);
    }

    public function testAMissingSubjectIsSentEmpty(): void
    {
        $response = $this->accepted();

        $this->transport($response)->send(new Email()->from('billing@example.com')->to('bob@example.org')->text('Hi'));

        self::assertSame('', $this->payload($response)['subject']);
    }

    public function testCustomHeadersAreForwardedAndDerivedOnesDropped(): void
    {
        $response = $this->accepted();
        $email = $this->email()
            ->sender('bounces@example.com')
            ->date(CarbonImmutable::parse('2026-11-30 10:00:00'))
            ->replyTo('ana@example.com');
        $email->getHeaders()->addTextHeader('X-Invoice', 'INV-1');
        $email->getHeaders()->addIdHeader('Message-ID', 'local@example.com');

        $this->transport($response)->send($email);

        self::assertSame(['X-Invoice' => 'INV-1'], $this->payload($response)['headers']);
    }

    public function testAbsentFieldsAreLeftOut(): void
    {
        $response = $this->accepted();

        $this->transport($response)->send($this->email());

        self::assertSame(['from', 'to', 'subject', 'text'], array_keys($this->payload($response)));
    }

    public function testABodyHeldAsAStreamIsRead(): void
    {
        $response = $this->accepted();
        $stream = fopen('php://memory', 'r+');
        self::assertNotFalse($stream);
        fwrite($stream, '<p>Your invoice</p>');

        $this->transport($response)->send($this->email()->html($stream));

        self::assertSame('<p>Your invoice</p>', $this->payload($response)['html']);
    }

    public function testAPlainMessageIsConvertedAndSent(): void
    {
        $response = $this->accepted();
        $headers = new Headers()
            ->addMailboxListHeader('From', ['billing@example.com'])
            ->addMailboxListHeader('To', ['bob@example.org'])
            ->addTextHeader('Subject', 'Released');

        $this->transport($response)->send(new Message($headers, new TextPart('Your invoice')));

        $payload = $this->payload($response);
        self::assertSame(['bob@example.org'], $payload['to']);
        self::assertSame('Released', $payload['subject']);
        self::assertSame('Your invoice', $payload['text']);
    }

    public function testARawMessageIsRefused(): void
    {
        $client = new MockHttpClient($this->accepted());

        try {
            $this->transport($client)->send(
                new RawMessage("Subject: Hi\r\n\r\nHi"),
                new Envelope(new Address('billing@example.com'), [new Address('bob@example.org')]),
            );
            self::fail('A raw message was sent');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('the message must be an instance of', $e->getMessage());
        }

        self::assertSame(0, $client->getRequestsCount());
    }

    public function testAMessageTooComplexToConvertIsRefused(): void
    {
        $headers = new Headers()
            ->addMailboxListHeader('From', ['billing@example.com'])
            ->addMailboxListHeader('To', ['bob@example.org']);

        try {
            $this->transport($this->accepted())->send(new Message($headers, new DataPart('bytes')));
            self::fail('The message was sent');
        } catch (RuntimeException $e) {
            self::assertInstanceOf(MimeRuntimeException::class, $e->getPrevious());
            self::assertStringContainsString('body is too complex', $e->getMessage());
        }
    }

    public function testTheApiMessageIdIsKept(): void
    {
        $sent = $this->transport($this->accepted())->send($this->email());

        self::assertSame(self::MESSAGE_ID, $sent?->getMessageId());
    }

    public function testTheEmailIdIsUsedWithoutAMessageId(): void
    {
        $sent = $this->transport($this->accepted(null))->send($this->email());

        self::assertSame('8f1d2c3b-4a5e-6f70-8910-a1b2c3d4e5f6', $sent?->getMessageId());
    }

    public function testAnApiErrorBecomesATransportException(): void
    {
        $response = new MockResponse((string) json_encode([
            'name' => 'from_domain_not_allowed',
            'message' => 'The from domain is not allowed for this API key.',
            'statusCode' => 422,
        ]), ['http_code' => 422]);

        try {
            $this->transport($response)->send($this->email());
            self::fail('The send was not refused');
        } catch (TransportException $e) {
            self::assertInstanceOf(InvalidRequestException::class, $e->getPrevious());
            self::assertSame('Unable to send an email: The from domain is not allowed for this API key.', $e->getMessage());
        }
    }

    public function testAConnectionFailureBecomesATransportException(): void
    {
        try {
            $this->transport(new MockResponse('', ['error' => 'Could not resolve host: api.mailkube.com']))->send($this->email());
            self::fail('The send did not fail');
        } catch (TransportException $e) {
            self::assertInstanceOf(ConnectionException::class, $e->getPrevious());
        }
    }

    public function testFailoverMovesOnWhenTheApiRefuses(): void
    {
        $unavailable = new MockResponse((string) json_encode([
            'name' => 'service_unavailable',
            'message' => 'Try again later.',
            'statusCode' => 503,
        ]), ['http_code' => 503]);

        $sent = new FailoverTransport([$this->transport($unavailable), new NullTransport()])->send($this->email());

        self::assertNotNull($sent);
        self::assertSame('POST', $unavailable->getRequestMethod());
    }

    public function testItNamesItself(): void
    {
        self::assertSame('mailkube+api://default', (string) $this->transport($this->accepted()));
    }

    private function transport(MockResponse | MockHttpClient $http): MailkubeApiTransport
    {
        $psr18 = new Psr18Client($http instanceof MockHttpClient ? $http : new MockHttpClient($http));

        return new MailkubeApiTransport(new Client(
            apiKey: 'mk_test',
            httpClient: $psr18,
            requestFactory: $psr18,
            streamFactory: $psr18,
        ));
    }

    private function email(): Email
    {
        return new Email()
            ->from('billing@example.com')
            ->to('bob@example.org')
            ->subject('Invoice INV-1')
            ->text('Your invoice');
    }

    private function accepted(?string $messageId = self::MESSAGE_ID): MockResponse
    {
        return new MockResponse((string) json_encode([
            'id' => '8f1d2c3b-4a5e-6f70-8910-a1b2c3d4e5f6',
            'message_id' => $messageId,
        ]), ['http_code' => 200]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(MockResponse $response): array
    {
        $body = $response->getRequestOptions()['body'];
        self::assertIsString($body);

        $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);

        return $payload;
    }
}
