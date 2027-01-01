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

namespace SolidInvoice\CoreBundle\Test;

use const PASSWORD_BCRYPT;
use PHPUnit\Framework\MockObject\Stub;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Test\Snapshot\MatchesStableHtmlSnapshot;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\UserBundle\Entity\User;
use Spatie\Snapshots\MatchesSnapshots;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockFileSessionStorage;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Uid\Ulid;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use function password_hash;

abstract class LiveComponentTest extends KernelTestCase
{
    use InteractsWithLiveComponents;
    use EnsureApplicationInstalled;
    use MatchesSnapshots;
    use MatchesStableHtmlSnapshot {
        MatchesStableHtmlSnapshot::assertMatchesHtmlSnapshot insteadof MatchesSnapshots;
    }

    protected KernelBrowser $client;

    protected Stub & CsrfTokenManagerInterface $csrfTokenManager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureSessionIsSet();

        $this->csrfTokenManager = $this->createStub(CsrfTokenManagerInterface::class);

        self::getContainer()
            ->set('security.csrf.token_manager', $this->csrfTokenManager);

        if (self::getContainer()->has('test.client')) {
            $this->client = self::getContainer()->get('test.client');
            $this->client->disableReboot();
        }

        $this->csrfTokenManager
            ->method('isTokenValid')
            ->willReturn(true);
    }

    protected function ensureSessionIsSet(): void
    {
        $request = new Request();
        $session = new Session(new MockFileSessionStorage());
        $session->start();

        $request->setSession($session);
        self::getContainer()->get('request_stack')->push($request);
    }

    protected function getUser(): User
    {
        $registry = self::getContainer()->get('doctrine');

        $userRepository = $registry->getRepository(User::class);
        $companyRepository = $registry->getRepository(Company::class);

        $user = $userRepository->findOneBy([]);

        /** @var Company[] $companies */
        $companies = $companyRepository->findAll();

        if (! $user) {
            $user = new User();
            $user->setEmail('test@example.com')
                ->setEnabled(true)
                ->setVerified(true)
                // password_hash() bypasses the test hasher config; PASSWORD_DEFAULT is bcrypt cost 12 on PHP 8.4.
                ->setPassword(password_hash('Password1', PASSWORD_BCRYPT, ['cost' => 4]));

            foreach ($companies as $company) {
                $user->addCompany($company);
            }

            $registry->getManager()->persist($user);
            $registry->getManager()->flush();
        }

        return $user;
    }

    /**
     * Selects the company the component's requests run as, the way the tenant switcher stores it in the
     * session. Call it after actingAs(): logging in starts a new session.
     */
    protected function selectCompany(Ulid $companyId): void
    {
        $container = $this->client->getContainer();
        $session = $container->get('session.factory')->createSession();
        $cookie = $this->client->getCookieJar()->get($session->getName());

        if ($cookie instanceof Cookie) {
            $session->setId($cookie->getValue());
        }

        $session->set($container->getParameter('solidworx_platform.multi_tenancy.session_key'), $companyId->toBase58());
        $session->save();

        $this->client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $this->client->getKernel()->shutdown();
        $this->client->getKernel()->boot();
    }

    protected function replaceUuid(string $content): string
    {
        $content = preg_replace('#[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{12}#', '91656880-2d93-11ef-933f-5a2cf21a5680', $content);
        return preg_replace('#[0-9A-f]{26}#', '01JBYEQCR7DJ2YW4EXP6FYJZCR', (string) $content);
    }

    protected function replaceChecksum(string $content): string
    {
        $content = preg_replace('#@checksum&quot;:&quot;(.*)&quot;#', '@checksum&quot;:&quot;REPLACED_CHECKSUM&quot;', $content);

        return preg_replace('#data-live-fingerprint-value="([^"]+)"#', 'data-live-fingerprint-value="REPLACED_FINGERPRINT"', (string) $content);
    }
}
