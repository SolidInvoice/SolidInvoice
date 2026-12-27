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

namespace SolidInvoice\InvoiceBundle\Action;

use Generator;
use SolidInvoice\CoreBundle\Response\FlashResponse;
use SolidInvoice\CoreBundle\Response\InvalidCsrfTokenResponse;
use SolidInvoice\InvoiceBundle\Cloner\InvoiceCloner;
use SolidInvoice\InvoiceBundle\Entity\RecurringInvoice;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final readonly class CloneRecurringInvoice
{
    public function __construct(
        private RouterInterface $router,
        private InvoiceCloner $cloner,
        private CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    public function __invoke(Request $request, RecurringInvoice $invoice): RedirectResponse
    {
        if (! $this->csrfTokenManager->isTokenValid(new CsrfToken('invoice_action', $request->request->getString('_token')))) {
            return new InvalidCsrfTokenResponse($this->router->generate('_invoices_view_recurring', ['id' => $invoice->getId()]));
        }

        $newInvoice = $this->cloner->clone($invoice);

        $route = $this->router->generate('_invoices_view_recurring', ['id' => $newInvoice->getId()]);

        return new class($route) extends RedirectResponse implements FlashResponse {
            public function getFlash(): Generator
            {
                yield FlashResponse::FLASH_SUCCESS => 'invoice.clone.success';
            }
        };
    }
}
