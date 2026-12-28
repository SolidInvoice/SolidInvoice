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

namespace SolidInvoice\CoreBundle\Listener;

use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantLock;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Ulid;

/**
 * Keeps an API or MCP request on the company its token was issued for.
 *
 * The authenticator binds the request to the token's company inside the firewall, but the platform's
 * TenantRequestListener runs later and re-resolves the tenant from the custom domain or the session.
 * Left alone, a user in two companies could act on one with a token issued for the other. A session
 * choice is overridden; a custom domain (which locks the tenant) belonging to another company is
 * refused.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: -8)]
final readonly class TokenTenantListener
{
    public const string ATTR_COMPANY_ID = 'token_company_id';

    public function __construct(
        private TenantContext $tenantContext,
        private TenantLock $tenantLock,
        private CompanySelector $companySelector,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (! $event->isMainRequest()) {
            return;
        }

        $tokenCompany = $event->getRequest()->attributes->get(self::ATTR_COMPANY_ID);

        if (! \is_string($tokenCompany)) {
            return;
        }

        $companyId = Ulid::fromString($tokenCompany);

        if ($this->tenantContext->getTenantId()?->equals($companyId) === true) {
            return;
        }

        if ($this->tenantLock->forbidsSwitchTo($companyId)) {
            $event->setResponse(new JsonResponse([
                'error' => 'access_denied',
                'error_description' => 'This access token was issued for a different company than the one this domain belongs to.',
            ], Response::HTTP_FORBIDDEN));

            return;
        }

        $this->companySelector->switchCompany($companyId);
    }
}
