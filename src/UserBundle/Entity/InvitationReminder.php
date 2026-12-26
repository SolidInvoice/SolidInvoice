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

namespace SolidInvoice\UserBundle\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;

/**
 * Records that the reminder for an invitation was sent, which the platform's invitation has no field for.
 *
 * It holds the expiry it was sent for: an invitation that is sent again gets a new one, and a new reminder.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE_NAME)]
class InvitationReminder
{
    final public const string TABLE_NAME = 'invitation_reminders';

    #[ORM\Column(name: 'expires_at', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $expiresAt;

    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne(targetEntity: Invitation::class)]
        #[ORM\JoinColumn(name: 'invitation_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
        private readonly Invitation $invitation,
    ) {
        $this->markSent();
    }

    public function markSent(): void
    {
        $this->expiresAt = $this->invitation->getExpiresAt();
    }
}
