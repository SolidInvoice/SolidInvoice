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

namespace SolidInvoice\ApiBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\ApiBundle\Test\ApiTestCase;
use SolidInvoice\ClientBundle\Entity\Client;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Listener\TokenTenantListener;
use SolidInvoice\CoreBundle\Test\Factory\CompanyFactory;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionFactoryInterface;
use function array_column;

/**
 * An API token only ever works on the company it was created for.
 */
#[CoversClass(TokenTenantListener::class)]
#[Group('functional')]
final class ApiTokenTenantTest extends ApiTestCase
{
    private Company $other;

    protected function getResourceClass(): string
    {
        return Client::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        ClientFactory::createOne(['name' => 'Token Company Client', 'company' => $this->company]);

        $this->other = CompanyFactory::createOne(['name' => 'Other Co']);
        $this->user->addCompany($this->other);
        $this->entityManager()->flush();

        $this->selector()->switchCompany($this->other->getId());
        ClientFactory::createOne(['name' => 'Other Company Client', 'company' => $this->other]);
        $this->selector()->reset();
    }

    public function testASessionOnAnotherCompanyDoesNotMoveTheToken(): void
    {
        $factory = self::getContainer()->get('session.factory');
        self::assertInstanceOf(SessionFactoryInterface::class, $factory);
        $sessionKey = self::getContainer()->getParameter('solidworx_platform.multi_tenancy.session_key');
        self::assertIsString($sessionKey);

        $session = $factory->createSession();
        $session->set($sessionKey, $this->other->getId()->toBase58());
        $session->save();
        self::$client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));

        $clients = $this->requestGetCollection('/api/clients');
        self::assertSame(['Token Company Client'], array_column($clients['member'], 'name'));

        $this->requestPost('/api/clients', ['name' => 'Created By Token']);
        $this->selector()->switchCompany($this->company->getId());
        self::assertNotNull($this->entityManager()->getRepository(Client::class)->findOneBy(['name' => 'Created By Token']));
    }

    public function testATokenStopsWorkingWhenItsUserLeavesTheCompany(): void
    {
        $this->user->removeCompany($this->company);
        $this->entityManager()->flush();

        self::$client->request('GET', '/api/clients', ['headers' => ['accept' => 'application/ld+json']]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    private function selector(): CompanySelector
    {
        $selector = self::getContainer()->get(CompanySelector::class);
        self::assertInstanceOf(CompanySelector::class, $selector);

        return $selector;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
