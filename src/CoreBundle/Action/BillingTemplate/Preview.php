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
use SolidInvoice\CoreBundle\Templates\BillingTemplatePreview;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Error\Error;

#[IsGranted(BillingTemplateVoter::MANAGE)]
final readonly class Preview
{
    public function __construct(
        private BillingTemplateRepository $templates,
        private BillingTemplatePreview $preview,
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Ulid $id): Response
    {
        $template = $this->templates->findOneBy(['id' => $id]) ?? throw new NotFoundHttpException();

        try {
            $html = $this->preview->render($template);
        } catch (Error) {
            return new Response($this->translator->trans('billing_template.error.preview'), Response::HTTP_UNPROCESSABLE_ENTITY, ['Content-Type' => 'text/plain']);
        }

        return new Response($html, headers: [
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "sandbox allow-same-origin; script-src 'none'; frame-ancestors 'self'",
        ]);
    }
}
