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

namespace SolidInvoice\UserBundle\Tests\Functional;

use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\McpBundle\Entity\ConsentGrant;
use SolidInvoice\McpBundle\Entity\McpAccessToken;
use SolidInvoice\McpBundle\Entity\McpRefreshToken;
use SolidInvoice\McpBundle\Entity\OAuthClient;
use SolidInvoice\NotificationBundle\Entity\TransportSetting;
use SolidInvoice\NotificationBundle\Entity\UserNotification;
use SolidInvoice\UserBundle\Entity\ApiToken;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Enum\SignupMethod;
use SolidInvoice\UserBundle\OAuth\GoogleIdentity;
use SolidInvoice\UserBundle\OAuth\GoogleUserProvisioner;
use SolidInvoice\UserBundle\OAuth\ProvisionedUser;
use SolidInvoice\UserBundle\Registration\UserRegistrar;
use SolidWorx\Toggler\ToggleInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Google proves who owns an email address. An account whose address was never proven may have been registered
 * by someone else, so what they set up must not open it afterwards.
 */
final class GoogleAccountLinkingTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private KernelBrowser $client;

    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        parent::setUp();

        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * @return iterable<string, array{bool, ?string, bool}>
     */
    public static function accounts(): iterable
    {
        yield 'address never proven' => [false, null, false];
        yield 'address never proven, already linked' => [false, 'google-id', false];
        yield 'address proven' => [true, null, true];
    }

    #[DataProvider('accounts')]
    public function testThePasswordOnlyKeepsWorkingWhenTheAddressWasProven(bool $verified, ?string $googleId, bool $works): void
    {
        $user = $this->register($verified);
        $user->setGoogleId($googleId);

        $this->em->flush();

        $provisioned = $this->signInWithGoogle();

        self::assertSame($user, $provisioned?->user);
        self::assertTrue($user->isVerified());
        self::assertSame('google-id', $user->getGoogleId());

        $this->client->request('GET', '/login');
        $this->client->submit($this->client->getCrawler()->filter('form')->form([
            '_username' => 'owner@solidinvoice.co',
            '_password' => 'chosen-at-registration',
        ]));

        self::assertSame($works, self::getContainer()->get('security.token_storage')->getToken() !== null);
    }

    public function testAChangedAddressIsNoLongerProven(): void
    {
        $user = $this->register(verified: true);

        self::assertTrue($user->setEmail('Owner@solidinvoice.co')->isVerified());
        self::assertFalse($user->setEmail('someone.else@solidinvoice.co')->isVerified());
    }

    public function testALinkedAccountIsResetWhenItsAddressDiffersOnlyInCase(): void
    {
        $user = $this->register(verified: false);
        $user->setEmail('Owner@solidinvoice.co')->setGoogleId('google-id');

        $this->em->flush();
        $password = $user->getPassword();

        $this->signInWithGoogle();

        self::assertNotSame($password, $user->getPassword());
        self::assertTrue($user->isVerified());
    }

    public function testAnOpenSessionOfAnUnprovenAccountEnds(): void
    {
        $user = $this->register(verified: false);
        $user->addCompany($this->em->find(Company::class, $this->company->getId()));

        $this->em->flush();
        $this->client->disableReboot();
        $this->client->loginUser($user);

        $this->client->request('GET', '/profile');
        self::assertResponseIsSuccessful();

        self::assertInstanceOf(ProvisionedUser::class, $this->signInWithGoogle());

        $this->client->request('GET', '/profile');
        self::assertResponseRedirects('/login');
    }

    public function testTokensOfAnUnprovenAccountAreRemovedInEveryCompanyButTwoFactorStaysOn(): void
    {
        $user = $this->register(verified: false);
        $user->setMobile('+27820000000');
        $user->setTotpSecret('SECRET')->enableEmailAuth(true)->setBackUpCodes(['123456']);

        $other = new Company();
        $other->setName('Other company');

        $this->em->persist($other);
        $user->addCompany($other);
        $this->em->flush();

        $this->inCompany($this->company, fn () => $this->createTokens($user));

        self::assertInstanceOf(ProvisionedUser::class, $this->inCompany($other, fn (): ?ProvisionedUser => $this->signInWithGoogle()));

        $this->inCompany($this->company, function (): void {
            foreach ([ApiToken::class, McpAccessToken::class, McpRefreshToken::class, ConsentGrant::class, TransportSetting::class] as $entity) {
                self::assertSame(0, $this->em->getRepository($entity)->count([]), $entity);
            }
        });
        self::assertNull($user->getMobile());
        self::assertTrue($user->isTotpAuthenticationEnabled());
        self::assertTrue($user->isEmailAuthEnabled());
        self::assertSame(['123456'], $user->getBackupCodes());
    }

    private function register(bool $verified): User
    {
        return new UserRegistrar(
            self::getContainer()->get('security.user_password_hasher'),
            $this->em->getRepository(User::class),
        )->register('owner@solidinvoice.co', 'chosen-at-registration', SignupMethod::Registration)->setVerified($verified);
    }

    private function signInWithGoogle(): ?ProvisionedUser
    {
        return new GoogleUserProvisioner($this->em, $this->createStub(ToggleInterface::class))
            ->findOrCreate(new GoogleIdentity('google-id', 'owner@solidinvoice.co', true, 'Ada', 'Lovelace'));
    }

    private function createTokens(User $user): void
    {
        $company = $this->em->find(Company::class, $this->company->getId());

        $apiToken = new ApiToken()->setName('Token')->setToken('token')->setUser($user);
        $apiToken->setCompany($company);

        $app = new OAuthClient()
            ->setName('App')
            ->setRedirectUris(['https://solidinvoice.co/cb'])
            ->setGrantTypes(['authorization_code'])
            ->setScopes(['mcp:read'])
            ->setTokenEndpointAuthMethod('none');

        $grant = new ConsentGrant()->setClient($app)->setUser($user)->setScopes(['mcp:read']);
        $grant->setCompany($company);

        $access = new McpAccessToken()->setOAuthClient($app)->setUser($user)->setScopeValues(['mcp:read']);
        $access->setIdentifier('access');
        $access->setExpiresAt(CarbonImmutable::now()->addHour());
        $access->setCompany($company);

        $refresh = new McpRefreshToken();
        $refresh->setIdentifier('refresh');
        $refresh->setAccessToken($access);
        $refresh->setExpiryDateTime(CarbonImmutable::now()->addHour());

        $channel = new TransportSetting()->setName('Chat')->setTransport('slack')->setSettings([])->setUser($user);
        $channel->setCompany($company);

        $notification = new UserNotification()->setEvent('invoice_paid')->setEmail(true)->setUser($user)->addTransport($channel);
        $notification->setCompany($company);

        foreach ([$apiToken, $app, $grant, $access, $refresh, $channel, $notification] as $entity) {
            $this->em->persist($entity);
        }

        $this->em->flush();
        self::assertSame(1, $this->em->getRepository(ApiToken::class)->count([]));
    }
}
