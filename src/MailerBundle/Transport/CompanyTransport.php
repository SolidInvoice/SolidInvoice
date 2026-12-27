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

use Closure;
use SolidInvoice\MailerBundle\Email\AccountEmailInterface;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * Resolves the transport for the active company on every send, so a long-running
 * process never reuses one company's mail settings for another.
 */
final readonly class CompanyTransport implements TransportInterface
{
    /**
     * @param Closure(bool): TransportInterface $resolve given whether to use the mail server of the instance
     * @param Closure(): void                   $close
     */
    public function __construct(
        private Closure $resolve,
        private Closure $close,
    ) {
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        return ($this->resolve)($message instanceof AccountEmailInterface)->send($message, $envelope);
    }

    /**
     * Called through the kernel.reset tag Symfony puts on mailer.transports.
     */
    public function close(): void
    {
        ($this->close)();
    }

    public function __toString(): string
    {
        return 'solidinvoice://company';
    }
}
