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

namespace SolidInvoice\SaasBundle\MessageHandler;

use DateTimeImmutable;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\MailerBundle\Mailer\AccountMailer;
use SolidInvoice\SaasBundle\Message\SendOnboardingEmailMessage;
use SolidInvoice\SaasBundle\Onboarding\OnboardingContext;
use SolidInvoice\SaasBundle\Onboarding\OnboardingEmailStepInterface;
use SolidInvoice\SaasBundle\Onboarding\OnboardingStepRegistry;
use SolidInvoice\SaasBundle\Onboarding\Step\VerifyEmailReminderStep;
use SolidInvoice\SettingsBundle\SystemConfig;
use SolidInvoice\UserBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Controller\Security\VerifyEmail;
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\EmailVerificationGateInterface;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Entity\Trial;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Address;
use Symfony\Component\Uid\Ulid;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;
use function get_object_vars;

/**
 * @see \SolidInvoice\SaasBundle\Tests\MessageHandler\SendOnboardingEmailHandlerTest
 */
#[AsMessageHandler]
final readonly class SendOnboardingEmailHandler
{
    public function __construct(
        private ManagerRegistry $registry,
        private OnboardingStepRegistry $stepRegistry,
        private CompanySelector $companySelector,
        private MailerInterface $mailer,
        private AccountMailer $accountMailer,
        private SystemConfig $systemConfig,
        private LoggerInterface $logger,
        private ClockInterface $clock,
        private EmailVerificationGateInterface $emailVerificationGate,
        private ?VerifyEmailHelperInterface $verifyEmailHelper = null,
    ) {
    }

    public function __invoke(SendOnboardingEmailMessage $message): void
    {
        // Clear any existing company scope up front, then guarantee it's reset
        // on every exit path (including early returns and exceptions) so a
        // skipped message never leaves the worker with tenant filtering off.
        $this->companySelector->reset();

        try {
            $userManager = $this->registry->getManagerForClass(User::class);
            $user = $userManager?->find(User::class, $message->userId);

            if (! $user instanceof User) {
                $this->logger->warning('Onboarding email skipped: user not found', [
                    'user_id' => $message->userId->toString(),
                    'step_key' => $message->stepKey,
                ]);
                return;
            }

            $subscription = $this->subscription($message, $user);

            if (! $subscription instanceof Subscription) {
                $this->logger->warning('Onboarding email skipped: no subscription', [
                    'user_id' => $message->userId->toString(),
                    'step_key' => $message->stepKey,
                ]);
                return;
            }

            $context = OnboardingContext::fromSubscription($user, $subscription, DateTimeImmutable::createFromInterface($this->clock->now()));

            if (! $context instanceof OnboardingContext) {
                $this->logger->warning('Onboarding email skipped: subscriber is not a Company', [
                    'user_id' => $message->userId->toString(),
                    'step_key' => $message->stepKey,
                ]);
                return;
            }

            $step = $this->stepRegistry->get($message->stepKey);

            if (! $step instanceof OnboardingEmailStepInterface) {
                $this->logger->warning('Onboarding email skipped: unknown step', [
                    'user_id' => $message->userId->toString(),
                    'step_key' => $message->stepKey,
                ]);
                return;
            }

            if (! $step::audience()->matches($subscription, $user, $context->now)) {
                // User upgraded, cancelled, or their trial ended between dispatch
                // and handling, so the step is no longer written for them.
                return;
            }

            // Mail to an address nobody has confirmed bounces, and bounces hurt the sending
            // reputation, so only the reminders whose job is to get it confirmed go to one.
            // The step still counts as done, so verifying later does not replay a backlog.
            if (! $step instanceof VerifyEmailReminderStep && $this->emailVerificationGate->isGated($user)) {
                $this->logger->info('Onboarding email skipped: email address not verified', [
                    'user_id' => $message->userId->toString(),
                    'step_key' => $message->stepKey,
                ]);
                return;
            }

            $this->companySelector->switchCompany($context->company->getId());

            // Re-checked because the user may have acted (verified, sent an
            // invoice) between the tick that dispatched this and now.
            if (! $step->shouldSend($context)) {
                $this->logger->info('Onboarding email skipped by step condition', [
                    'user_id' => $message->userId->toString(),
                    'step_key' => $message->stepKey,
                ]);
                return;
            }

            $email = $step->createEmail($context);

            $mailer = $this->mailer;

            // Only the verify reminders get past the check above for an unverified
            // user; they carry the link that fixes it. The helper only exists when
            // verification is enabled.
            if ($this->verifyEmailHelper instanceof VerifyEmailHelperInterface && $this->emailVerificationGate->isGated($user)) {
                $mailer = $this->accountMailer;
                $email->context($email->getContext() + [
                    'verify_url' => $this->verifyEmailHelper->generateSignature(
                        VerifyEmail::ROUTE_NAME,
                        $user->getId()->toString(),
                        (string) $user->getEmail(),
                        ['id' => $user->getId()->toBase58()],
                    )->getSignedUrl(),
                ]);
            }

            $email->to(Address::create((string) $user->getEmail()));

            $fromAddress = $this->systemConfig->get('email/from_address');
            $fromName = $this->systemConfig->get('email/from_name');

            if ($fromAddress !== null && $fromAddress !== '') {
                $email->from(new Address($fromAddress, $fromName ?? ''));
            }

            try {
                $mailer->send($email);

                $this->logger->info('Sent onboarding email', [
                    'user_id' => $message->userId->toString(),
                    'step_key' => $message->stepKey,
                ]);
            } catch (TransportExceptionInterface $e) {
                $this->logger->error('Failed to send onboarding email', [
                    'user_id' => $message->userId->toString(),
                    'step_key' => $message->stepKey,
                    'exception' => $e->getMessage(),
                ]);

                // Re-throw so Messenger can retry with its exponential backoff.
                throw $e;
            }
        } finally {
            $this->companySelector->reset();
        }
    }

    private function subscription(SendOnboardingEmailMessage $message, User $user): ?Subscription
    {
        // Not $message->subscriptionId: a message serialized before the property
        // existed unserializes with it uninitialized, and reading that throws.
        // get_object_vars() leaves uninitialized properties out.
        $subscriptionId = get_object_vars($message)['subscriptionId'] ?? null;

        if ($subscriptionId instanceof Ulid) {
            return $this->registry->getManagerForClass(Subscription::class)?->find(Subscription::class, $subscriptionId);
        }

        $trial = $this->registry->getManagerForClass(Trial::class)?->getRepository(Trial::class)->findOneBy(['user' => $user]);

        return $trial instanceof Trial ? $trial->getSubscription() : null;
    }
}
