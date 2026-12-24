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

namespace SolidInvoice\UserBundle\Command;

use Carbon\CarbonImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use SolidInvoice\UserBundle\Email\InvitationReminderEmail;
use SolidWorx\Platform\PlatformBundle\Console\Command;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Invitation\AcceptInvitation;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationTokens;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Scheduler\Attribute\AsCronTask;
use function sprintf;

/**
 * @see \SolidInvoice\UserBundle\Tests\Command\SendInvitationExpiryRemindersCommandTest
 */
#[AsCommand(
    name: 'solidinvoice:invitations:send-expiry-reminders',
    description: 'Send a reminder email for invitations that are about to expire',
)]
#[AsCronTask('#daily', schedule: 'send_invitation_expiry_reminders')]
final class SendInvitationExpiryRemindersCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly InvitationRepository $invitations,
        private readonly InvitationTokens $tokens,
        private readonly EmailLinkContext $linkContext,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly MailerInterface $mailer,
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        $sent = 0;

        foreach ($this->findDue() as $invitation) {
            // Only the token's hash is stored, so a reminder needs a new link. It keeps the original expiry.
            ['token' => $token, 'hash' => $hash] = $this->tokens->generate();
            $invitation->renew($hash, $invitation->getExpiresAt());

            $this->mailer->send(new InvitationReminderEmail($invitation, $this->linkContext->build(
                fn (): string => $this->urlGenerator->generate(AcceptInvitation::ROUTE_NAME, ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL),
            )));

            // One at a time: a failed send must not lose the links already sent.
            $this->entityManager->flush();
            ++$sent;
        }

        $this->io->success(sprintf('Sent %d invitation expiry reminder(s).', $sent));

        return self::SUCCESS;
    }

    /**
     * The open invitations in their second-last day.
     *
     * ponytail: the one-day window is what limits it to one reminder, so a day the scheduler does not
     * run sends none, and running it twice in a day sends two. Store a sent date if that matters.
     *
     * @return list<Invitation>
     */
    private function findDue(): array
    {
        $now = CarbonImmutable::now();

        return $this->invitations->createQueryBuilder('i')
            ->where('i.acceptedAt IS NULL')
            ->andWhere('i.revokedAt IS NULL')
            ->andWhere('i.expiresAt > :from')
            ->andWhere('i.expiresAt <= :until')
            ->setParameter('from', $now->addDay(), Types::DATETIME_IMMUTABLE)
            ->setParameter('until', $now->addDays(2), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult();
    }
}
