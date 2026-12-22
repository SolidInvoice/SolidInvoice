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

namespace SolidInvoice\CoreBundle\Action\BillingTemplate;

use SolidInvoice\CoreBundle\Repository\BillingTemplateRepository;
use SolidInvoice\CoreBundle\Security\BillingTemplateVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Ulid;

#[IsGranted(BillingTemplateVoter::MANAGE)]
final class Change extends AbstractController
{
    public function __construct(
        private readonly BillingTemplateRepository $templates
    ) {
    }

    public function __invoke(Request $request, Ulid $id, string $operation): RedirectResponse
    {
        $template = $this->templates->findOneBy(['id' => $id]) ?? throw $this->createNotFoundException();
        if (! $this->isCsrfTokenValid('billing_template_' . $operation . '_' . $id->toBase58(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        if ('activate' === $operation) {
            $this->templates->activate($template);
        } elseif ('deactivate' === $operation) {
            $template->setActive(false);
            $this->templates->save($template);
        } elseif ('delete' === $operation) {
            if ($template->isActive()) {
                throw new ConflictHttpException();
            }

            $this->templates->remove($template);
        }

        return $this->redirectToRoute('_settings', ['section' => 'design']);
    }
}
