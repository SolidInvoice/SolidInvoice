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
use Doctrine\ORM\Query\Expr\Join;
use Psr\Log\LoggerInterface;
use SolidInvoice\UserBundle\Email\InvitationReminderEmail;
use SolidInvoice\UserBundle\Entity\InvitationReminder;
use SolidWorx\Platform\PlatformBundle\Console\Command;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Invitation\AcceptInvitation;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationTokens;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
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
    /**
     * Number of days before expiry that the reminder is sent.
     */
    private const int REMINDER_DAYS_BEFORE = 2;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly InvitationRepository $invitations,
        private readonly InvitationTokens $tokens,
        private readonly EmailLinkContext $linkContext,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        $sent = 0;

        foreach ($this->findDue() as $invitation) {
            // Only the token's hash is stored, so a reminder needs a new link. It keeps the original expiry.
            ['token' => $token, 'hash' => $hash] = $this->tokens->generate();
            $previousHash = $invitation->getTokenHash();
            $url = $this->linkContext->build(
                fn (): string => $this->urlGenerator->generate(AcceptInvitation::ROUTE_NAME, ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL),
            );

            // Stored before it is sent, so nobody is emailed a link that does not work.
            $invitation->renew($hash, $invitation->getExpiresAt());
            $this->entityManager->flush();

            try {
                $this->mailer->send(new InvitationReminderEmail($invitation, $url));
            } catch (TransportExceptionInterface $e) {
                // The link they already have must keep working. The next run tries again.
                $invitation->renew($previousHash, $invitation->getExpiresAt());
                $this->entityManager->flush();
                $this->logger->error('An invitation expiry reminder could not be sent.', ['exception' => $e]);

                continue;
            }

            $this->markReminded($invitation);
            ++$sent;
        }

        $this->io->success(sprintf('Sent %d invitation expiry reminder(s).', $sent));

        return self::SUCCESS;
    }

    private function markReminded(Invitation $invitation): void
    {
        $reminder = $this->entityManager->find(InvitationReminder::class, $invitation->getId());

        if ($reminder instanceof InvitationReminder) {
            $reminder->markSent();
        } else {
            $this->entityManager->persist(new InvitationReminder($invitation));
        }

        $this->entityManager->flush();
    }

    /**
     * The open invitations that expire soon and have had no reminder for that expiry.
     *
     * @return list<Invitation>
     */
    private function findDue(): array
    {
        $now = CarbonImmutable::now();

        return $this->invitations->createQueryBuilder('i')
            ->leftJoin(InvitationReminder::class, 'r', Join::ON, 'r.invitation = i AND r.expiresAt = i.expiresAt')
            ->where('i.acceptedAt IS NULL')
            ->andWhere('i.revokedAt IS NULL')
            ->andWhere('i.expiresAt > :now')
            ->andWhere('i.expiresAt <= :until')
            ->andWhere('r.invitation IS NULL')
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->setParameter('until', $now->addDays(self::REMINDER_DAYS_BEFORE), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult();
    }
}
