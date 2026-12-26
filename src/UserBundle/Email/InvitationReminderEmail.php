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

namespace SolidInvoice\UserBundle\Email;

use SolidInvoice\MailerBundle\Email\MessageSubjectParametersInterface;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;

final class InvitationReminderEmail extends TemplatedEmail implements MessageSubjectParametersInterface
{
    public function __construct(
        private readonly Invitation $invitation,
        string $acceptUrl,
    ) {
        parent::__construct();

        $this->to($invitation->getEmail());
        $this->subject('invitation.reminder.title');
        $this->htmlTemplate('@SolidInvoiceUser/Email/invitation_reminder.html.twig');
        $this->context(['invitation' => $invitation, 'acceptUrl' => $acceptUrl]);
    }

    public function getMessageSubjectParameters(): array
    {
        return ['%company%' => $this->invitation->getTenant()->getName()];
    }
}
