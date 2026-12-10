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

namespace SolidInvoice\McpBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\CoreBundle\Test\Factory\CompanyFactory;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\McpBundle\Security\McpOAuthAuthenticator;
use SolidInvoice\McpBundle\Security\McpTokenTenantListener;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantLock;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantRequestListener;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Ulid;

/**
 * The platform resolves the tenant (custom domain, then session) after the firewall has bound an
 * MCP request to its token's company. The token's company must win, or a user in two companies
 * could act on one with a token they consented for the other.
 */
#[CoversClass(McpTokenTenantListener::class)]
#[Group('functional')]
final class TokenTenantTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testRunsAfterThePlatformResolvesTheTenant(): void
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        $priorities = [];
        foreach ($dispatcher->getListeners(KernelEvents::REQUEST) as $listener) {
            $object = \is_array($listener) ? $listener[0] : $listener;
            if ($object instanceof McpTokenTenantListener || $object instanceof TenantRequestListener) {
                $priorities[$object::class] = $dispatcher->getListenerPriority(KernelEvents::REQUEST, $listener);
            }
        }

        self::assertArrayHasKey(McpTokenTenantListener::class, $priorities);
        self::assertArrayHasKey(TenantRequestListener::class, $priorities);
        self::assertLessThan($priorities[TenantRequestListener::class], $priorities[McpTokenTenantListener::class]);
    }

    public function testRestoresTheTokenCompanyWhenTheSessionPickedAnother(): void
    {
        $foreign = $this->foreignCompanyId();
        $this->selector()->switchCompany($foreign);

        $event = $this->dispatch($this->company->getId());

        self::assertNull($event->getResponse());
        self::assertTrue($this->company->getId()->equals($this->tenantContext()->getTenantId()));
    }

    public function testRefusesATokenUsedOnAnotherCompanysDomain(): void
    {
        $foreign = $this->foreignCompanyId();
        $this->selector()->switchCompany($foreign);
        $this->lock()->lock($foreign);

        $response = $this->dispatch($this->company->getId())->getResponse();

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertTrue($foreign->equals($this->tenantContext()->getTenantId()));
    }

    public function testLeavesTheTenantAloneWhenItAlreadyMatches(): void
    {
        $this->selector()->switchCompany($this->company->getId());
        $this->lock()->lock($this->company->getId());

        $event = $this->dispatch($this->company->getId());

        self::assertNull($event->getResponse());
        self::assertTrue($this->company->getId()->equals($this->tenantContext()->getTenantId()));
    }

    public function testIgnoresRequestsWithoutAnMcpToken(): void
    {
        $foreign = $this->foreignCompanyId();
        $this->selector()->switchCompany($foreign);

        $request = Request::create('/_mcp', Request::METHOD_POST);
        $event = new RequestEvent(self::$kernel, $request, HttpKernelInterface::MAIN_REQUEST);
        $this->listener()($event);

        self::assertNull($event->getResponse());
        self::assertTrue($foreign->equals($this->tenantContext()->getTenantId()));
    }

    protected function tearDown(): void
    {
        $this->lock()->reset();

        parent::tearDown();
    }

    private function dispatch(Ulid $tokenCompany): RequestEvent
    {
        $request = Request::create('/_mcp', Request::METHOD_POST);
        $request->attributes->set(McpOAuthAuthenticator::ATTR_COMPANY_ID, $tokenCompany->toBase58());

        $event = new RequestEvent(self::$kernel, $request, HttpKernelInterface::MAIN_REQUEST);
        $this->listener()($event);

        return $event;
    }

    private function foreignCompanyId(): Ulid
    {
        $id = CompanyFactory::createOne(['name' => 'Foreign Co'])->getId();
        self::assertInstanceOf(Ulid::class, $id);

        return $id;
    }

    private function listener(): McpTokenTenantListener
    {
        return new McpTokenTenantListener($this->tenantContext(), $this->lock(), $this->selector());
    }

    private function selector(): CompanySelector
    {
        $selector = self::getContainer()->get(CompanySelector::class);
        self::assertInstanceOf(CompanySelector::class, $selector);

        return $selector;
    }

    private function tenantContext(): TenantContext
    {
        $context = self::getContainer()->get(TenantContext::class);
        self::assertInstanceOf(TenantContext::class, $context);

        return $context;
    }

    private function lock(): TenantLock
    {
        $lock = self::getContainer()->get(TenantLock::class);
        self::assertInstanceOf(TenantLock::class, $lock);

        return $lock;
    }
}
