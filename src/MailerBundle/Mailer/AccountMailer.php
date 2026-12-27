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

use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * Sends the emails that open or prove an account, such as password reset links, through the mail server of the
 * instance. Every member can change the mail server of their company, and would be able to read them there.
 *
 * Without a company in scope, neither the mail server nor the sender of a company is used.
 *
 * @see \SolidInvoice\MailerBundle\Tests\Functional\AccountMailTest
 */
final readonly class AccountMailer implements MailerInterface
{
    public function __construct(
        private MailerInterface $mailer,
        private TenantContext $tenantContext,
    ) {
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        $this->tenantContext->push(null);

        try {
            $this->mailer->send($message, $envelope);
        } finally {
            $this->tenantContext->pop();
        }
    }
}
