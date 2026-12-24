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

namespace SolidInvoice\UserBundle\Tests\Command;

use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Test\Traits\ConsoleTesterTrait;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\UserBundle\Command\SendInvitationExpiryRemindersCommand;
use SolidWorx\Platform\PlatformBundle\Console\IO;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationManager;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Tester\Constraint\CommandIsSuccessful;
use Zenstruck\Mailer\Test\InteractsWithMailer;
use function rewind;
use function str_replace;
use function stream_get_contents;

#[Group('functional')]
#[CoversClass(SendInvitationExpiryRemindersCommand::class)]
final class SendInvitationExpiryRemindersCommandTest extends KernelTestCase
{
    use EnsureApplicationInstalled;
    use InteractsWithMailer;
    use ConsoleTesterTrait;

    public function testRemindsInvitationsAboutToExpire(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $company = $em->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);

        $now = CarbonImmutable::now();

        foreach ([
            'soon@example.com' => $now->addHours(36),
            'later@example.com' => $now->addDays(3),
            'reminded@example.com' => $now->addHours(12),
            'expired@example.com' => $now->subHour(),
        ] as $email => $expiresAt) {
            $em->persist(new Invitation($company, $email, 'member', hash('sha256', $email), null, $expiresAt));
        }

        $em->persist($revoked = new Invitation($company, 'revoked@example.com', 'member', hash('sha256', 'revoked'), null, $now->addHours(36)));
        $revoked->revoke();
        $em->flush();

        self::assertStringContainsString('Sent 1 invitation expiry reminder(s).', $this->runTestCommand());

        $this->mailer()->sentEmails()->assertCount(1);
        $body = (string) $this->mailer()->sentEmails()->whereTo('soon@example.com')->first()->getHtmlBody();

        // The emailed link opens the invitation, and the reminder did not extend it.
        self::assertSame(1, preg_match('#/invitation/([A-Za-z0-9_.-]+)#', $body, $matches));
        $found = self::getContainer()->get(InvitationManager::class)->find($matches[1]);
        self::assertSame('soon@example.com', $found->getEmail());
        self::assertSame($now->addHours(36)->getTimestamp(), $found->getExpiresAt()->getTimestamp());
    }

    private function runTestCommand(): string
    {
        $application = new Application(self::bootKernel());

        /** @var LazyCommand $lazyCommand */
        $lazyCommand = $application->find('solidinvoice:invitations:send-expiry-reminders');

        /** @var SendInvitationExpiryRemindersCommand $command */
        $command = $lazyCommand->getCommand();
        $this->initOutput([]);
        $this->input = new ArrayInput([]);
        $this->input->setStream(self::createStream([]));

        $command->setIo(new IO($this->input, $this->output));

        $this->statusCode = $command->run($this->input, $this->output);

        Assert::assertThat($this->statusCode, new CommandIsSuccessful());

        rewind($this->output->getStream());

        $display = stream_get_contents($this->output->getStream());
        return str_replace(\PHP_EOL, "\n", $display);
    }
}
