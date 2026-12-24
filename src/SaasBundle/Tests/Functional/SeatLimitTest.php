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

namespace SolidInvoice\SaasBundle\Tests\Functional;

use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\SaasBundle\Feature\Feature;
use SolidInvoice\Test\SaasKernel;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Exception\SeatLimitReachedException;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationManager;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationTokens;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\PlanFeature;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Runs against the real FeatureGate, with the seats coming from the company's plan.
 */
#[Group('functional')]
final class SeatLimitTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private mixed $previousPlatform = null;

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    #[Before(10)]
    public function useSaasPlatform(): void
    {
        $this->previousPlatform = $_SERVER['SOLIDINVOICE_PLATFORM'] ?? null;
        $_SERVER['SOLIDINVOICE_PLATFORM'] = $_ENV['SOLIDINVOICE_PLATFORM'] = 'saas';
    }

    #[After]
    public function resetPlatform(): void
    {
        CarbonImmutable::setTestNow();

        if ($this->previousPlatform === null) {
            unset($_SERVER['SOLIDINVOICE_PLATFORM'], $_ENV['SOLIDINVOICE_PLATFORM']);
        } else {
            $_SERVER['SOLIDINVOICE_PLATFORM'] = $_ENV['SOLIDINVOICE_PLATFORM'] = $this->previousPlatform;
        }
    }

    public function testMembersAndOpenInvitationsBothUseSeats(): void
    {
        $this->subscribe(seats: 2);
        $inviter = $this->createMember();

        $this->invite('first@acmeplumbing.co.za', $inviter);

        $this->expectException(SeatLimitReachedException::class);
        $this->invite('second@acmeplumbing.co.za', $inviter);
    }

    public function testRevokingAnInvitationFreesItsSeat(): void
    {
        $this->subscribe(seats: 2);
        $inviter = $this->createMember();

        $first = $this->invite('first@acmeplumbing.co.za', $inviter);
        $this->manager()->revoke($first, $inviter);

        self::assertTrue($this->invite('second@acmeplumbing.co.za', $inviter)->isPending());
    }

    public function testAnExpiredInvitationCannotBeSentAgainWithoutAFreeSeat(): void
    {
        $this->subscribe(seats: 2);
        $inviter = $this->createMember();

        $expired = $this->invite('first@acmeplumbing.co.za', $inviter);
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addDays(8));
        $this->invite('second@acmeplumbing.co.za', $inviter);

        $this->expectException(SeatLimitReachedException::class);
        $this->manager()->resend($expired, $inviter);
    }

    public function testUnlimitedPlanHasNoSeatLimit(): void
    {
        $this->subscribe(seats: -1);
        $inviter = $this->createMember();

        foreach (range(1, 6) as $i) {
            self::assertTrue($this->invite("person{$i}@acmeplumbing.co.za", $inviter)->isPending());
        }
    }

    public function testTheInvitationHoldingTheLastSeatCanBeAccepted(): void
    {
        $this->subscribe(seats: 2);
        $invitation = $this->invite('invited@acmeplumbing.co.za', $this->createMember());
        $invited = UserFactory::createOne(['email' => 'invited@acmeplumbing.co.za', 'companies' => []]);

        $this->manager()->accept($invitation, $invited);

        self::assertSame(2, $this->memberCount());
    }

    public function testAnInvitationCannotBeAcceptedAfterADowngrade(): void
    {
        $this->subscribe(seats: 2);
        $token = $this->tokenFor($this->invite('invited@acmeplumbing.co.za', $this->createMember()));
        $this->downgrade(seats: 1);

        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->request(Request::METHOD_GET, '/invitation/' . $token);
        self::assertResponseIsSuccessful();
        $client->submit($client->getCrawler()->filter('form')->form([
            'invitation_registration[firstName]' => 'Ann',
            'invitation_registration[lastName]' => 'Smith',
            'invitation_registration[password][first]' => 'Sup3rStr0ngP@ssw0rd',
            'invitation_registration[password][second]' => 'Sup3rStr0ngP@ssw0rd',
            'invitation_registration[acceptTerms]' => '1',
        ]));

        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, $this->memberCount());
        // The refused sign-up leaves no account behind.
        UserFactory::assert()->notExists(['email' => 'invited@acmeplumbing.co.za']);
    }

    private function createPlan(int $seats): Plan
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $plan = new Plan()->setName('Seats')->setPlanId('seats-' . $seats)->setPrice(1000)->setActive(true);
        $em->persist($plan);
        $em->persist(new PlanFeature()
            ->setPlan($plan)
            ->setFeatureKey(Feature::TeamSeats->value)
            ->setType(Feature::TeamSeats->getType())
            ->setValue($seats));

        return $plan;
    }

    private function subscribe(int $seats): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist(new Subscription()
            ->setSubscriber($this->company())
            ->setPlan($this->createPlan($seats))
            ->setStatus(SubscriptionStatus::ACTIVE)
            ->setStartDate(CarbonImmutable::now()->subDay())
            ->setEndDate(CarbonImmutable::now()->addYear()));
        $em->flush();
    }

    private function downgrade(int $seats): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->getRepository(Subscription::class)->findOneBy([])?->setPlan($this->createPlan($seats));
        $em->flush();
    }

    private function createMember(): User
    {
        return UserFactory::createOne(['companies' => [$this->company()]]);
    }

    private function company(): Company
    {
        $company = self::getContainer()->get(EntityManagerInterface::class)->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);

        return $company;
    }

    private function manager(): InvitationManager
    {
        self::getContainer()->get(CompanySelector::class)->switchCompany($this->company->getId());

        return self::getContainer()->get(InvitationManager::class);
    }

    private function invite(string $email, User $inviter): Invitation
    {
        return $this->manager()->invite($this->company(), $email, 'member', $inviter);
    }

    private function tokenFor(Invitation $invitation): string
    {
        ['token' => $token, 'hash' => $hash] = self::getContainer()->get(InvitationTokens::class)->generate();
        $invitation->renew($hash, $invitation->getExpiresAt());
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        return $token;
    }

    private function memberCount(): int
    {
        return self::getContainer()->get(UserTenantRepository::class)->countActive($this->company->getId());
    }
}
