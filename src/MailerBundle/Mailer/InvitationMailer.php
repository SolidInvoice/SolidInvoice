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

namespace SolidInvoice\MailerBundle\Mailer;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\BodyRendererInterface;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\RawMessage;
use function str_starts_with;

/**
 * Sends invitations through the mail server of the instance when it has one, because the link in them creates a
 * verified account. Otherwise the company's mail server is the only one that can deliver them.
 *
 * @see \SolidInvoice\MailerBundle\Tests\Functional\AccountMailTest
 */
final readonly class InvitationMailer implements MailerInterface
{
    public function __construct(
        private MailerInterface $mailer,
        private AccountMailer $accountMailer,
        private BodyRendererInterface $bodyRenderer,
        #[Autowire(env: 'SOLIDINVOICE_MAILER_DSN')]
        private string $instanceDsn,
    ) {
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        if ($this->instanceDsn === '' || str_starts_with($this->instanceDsn, 'null:')) {
            $this->mailer->send($message, $envelope);

            return;
        }

        // Rendered while the company is still in scope, so the email keeps its name and branding.
        if ($message instanceof Message) {
            $this->bodyRenderer->render($message);
        }

        $this->accountMailer->send($message, $envelope);
    }
}
