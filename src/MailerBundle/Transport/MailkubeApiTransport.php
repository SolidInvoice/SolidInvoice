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

namespace SolidInvoice\MailerBundle\Transport;

use Exception;
use Mailkube\Client;
use Mailkube\Exception\MailkubeException;
use Mailkube\Model\Attachment;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;
use function array_map;
use function array_splice;
use function array_values;
use function count;
use function get_debug_type;
use function in_array;
use function is_resource;
use function is_string;
use function rewind;
use function sprintf;
use function stream_get_contents;
use function stream_get_meta_data;
use function strtolower;

/**
 * Sends through the Mailkube SDK, which owns the request format, so this extends
 * AbstractTransport rather than AbstractApiTransport.
 *
 * @see \SolidInvoice\MailerBundle\Tests\Transport\MailkubeApiTransportTest
 */
final class MailkubeApiTransport extends AbstractTransport
{
    /**
     * Set from the message fields or by the API itself.
     */
    private const array IGNORED_HEADERS = [
        'from',
        'to',
        'cc',
        'bcc',
        'reply-to',
        'sender',
        'subject',
        'date',
        'message-id',
        'mime-version',
        'content-type',
        'content-transfer-encoding',
    ];

    public function __construct(
        private readonly Client $client,
        ?EventDispatcherInterface $dispatcher = null,
        ?LoggerInterface $logger = null,
    ) {
        parent::__construct($dispatcher, $logger);
    }

    public function __toString(): string
    {
        return 'mailkube+api://default';
    }

    protected function doSend(SentMessage $message): void
    {
        // As AbstractApiTransport::doSendHttp(), so a plain Message sends too.
        $original = $message->getOriginalMessage();
        if (! $original instanceof Message) {
            throw new RuntimeException(sprintf('Unable to send message with the "%s" transport: the message must be an instance of "%s" (got "%s"). An API transport builds its payload from the message fields; use an SMTP transport to send a raw message.', self::class, Message::class, get_debug_type($original)));
        }

        try {
            $email = MessageConverter::toEmail($original);
        } catch (Exception $e) {
            throw new RuntimeException(sprintf('Unable to send message with the "%s" transport: ', self::class) . $e->getMessage(), 0, $e);
        }

        try {
            $sent = $this->client->emails->send(...$this->getPayload($email, $message->getEnvelope()));
        } catch (MailkubeException $e) {
            // Failover and round-robin transports only move on after a TransportException.
            throw new TransportException(sprintf('Unable to send an email: %s', $e->getMessage()), 0, $e);
        }

        $message->setMessageId($sent->messageId ?? $sent->id);
    }

    /**
     * @return array{from: string, to: list<string>, subject: string, html?: string, text?: string, cc?: list<string>, bcc?: list<string>, replyTo?: list<string>, headers?: array<string, string>, attachments?: list<Attachment>}
     */
    private function getPayload(Email $email, Envelope $envelope): array
    {
        $payload = [
            'from' => $envelope->getSender()->toString(),
            'to' => $this->addresses($this->getRecipients($email, $envelope)),
            'subject' => $email->getSubject() ?? '',
        ];

        $html = $this->body($email->getHtmlBody());
        if (null !== $html && '' !== $html) {
            $payload['html'] = $html;
        }

        $text = $this->body($email->getTextBody());
        if (null !== $text && '' !== $text) {
            $payload['text'] = $text;
        }

        if ([] !== $email->getCc()) {
            $payload['cc'] = $this->addresses($email->getCc());
        }

        if ([] !== $email->getBcc()) {
            $payload['bcc'] = $this->addresses($email->getBcc());
        }

        if ([] !== $email->getReplyTo()) {
            $payload['replyTo'] = $this->addresses($email->getReplyTo());
        }

        $headers = [];
        foreach ($email->getHeaders()->all() as $header) {
            if (! in_array(strtolower($header->getName()), self::IGNORED_HEADERS, true)) {
                $headers[$header->getName()] = $header->getBodyAsString();
            }
        }

        if ([] !== $headers) {
            $payload['headers'] = $headers;
        }

        $attachments = [];
        foreach ($email->getAttachments() as $part) {
            $attachments[] = Attachment::fromBytes($part->getFilename() ?? 'attachment', $part->getBody(), $part->getContentType());
        }

        if ([] !== $attachments) {
            $payload['attachments'] = $attachments;
        }

        return $payload;
    }

    /**
     * The envelope lists To, then Cc, then Bcc. Removing the last occurrence of each copy keeps a
     * To recipient who also gets a Bcc copy, and addresses are compared by value because an
     * explicit envelope may hold its own Address objects.
     *
     * @return list<Address>
     */
    private function getRecipients(Email $email, Envelope $envelope): array
    {
        $recipients = array_values($envelope->getRecipients());

        foreach ([...$email->getCc(), ...$email->getBcc()] as $copy) {
            $address = strtolower($copy->getAddress());

            for ($i = count($recipients) - 1; $i >= 0; --$i) {
                if (strtolower($recipients[$i]->getAddress()) === $address) {
                    array_splice($recipients, $i, 1);

                    break;
                }
            }
        }

        return [] === $recipients ? array_values($email->getTo()) : $recipients;
    }

    /**
     * @param array<Address> $addresses
     *
     * @return list<string>
     */
    private function addresses(array $addresses): array
    {
        return array_values(array_map(static fn (Address $address): string => $address->toString(), $addresses));
    }

    /**
     * @param resource|string|null $body
     */
    private function body(mixed $body): ?string
    {
        if (is_resource($body)) {
            if (stream_get_meta_data($body)['seekable']) {
                rewind($body);
            }

            $body = stream_get_contents($body);
        }

        return is_string($body) ? $body : null;
    }
}
