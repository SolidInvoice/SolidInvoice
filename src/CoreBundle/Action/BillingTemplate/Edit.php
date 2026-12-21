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

use SolidInvoice\CoreBundle\Company\CompanySelectorInterface;
use SolidInvoice\CoreBundle\Entity\BillingTemplate;
use SolidInvoice\CoreBundle\Form\Type\BillingTemplateType;
use SolidInvoice\CoreBundle\Pdf\Generator;
use SolidInvoice\CoreBundle\Repository\BillingTemplateRepository;
use SolidInvoice\CoreBundle\Repository\CompanyRepository;
use SolidInvoice\CoreBundle\Response\PdfResponse;
use SolidInvoice\CoreBundle\Security\BillingTemplateVoter;
use SolidInvoice\CoreBundle\Templates\BillingDocumentType;
use SolidInvoice\CoreBundle\Templates\BillingTemplateChannel;
use SolidInvoice\CoreBundle\Templates\BillingTemplateRenderer;
use SolidInvoice\CoreBundle\Templates\PreviewInvoiceFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Error\Error as TwigError;
use function sprintf;

#[IsGranted(BillingTemplateVoter::MANAGE)]
final class Edit extends AbstractController
{
    public function __construct(
        private readonly CompanySelectorInterface $selector,
        private readonly CompanyRepository $companies,
        private readonly BillingTemplateRepository $templates,
        private readonly PreviewInvoiceFactory $samples,
        private readonly BillingTemplateRenderer $renderer,
        private readonly Generator $pdf,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Request $request, BillingDocumentType $type, BillingTemplateChannel $channel, ?Ulid $id = null): Response
    {
        $companyId = $this->selector->getCompany() ?? throw $this->createAccessDeniedException();
        $company = $this->companies->find($companyId) ?? throw $this->createNotFoundException();
        $template = null;
        if ($id instanceof Ulid) {
            $template = $this->templates->findOneBy(['id' => $id, 'tenant' => $company, 'documentType' => $type, 'channel' => $channel])
                ?? throw $this->createNotFoundException();
        }

        $preview = $request->request->getString('preview');
        $form = $this->createForm(BillingTemplateType::class, [
            'name' => $template?->getName(),
            'content' => $template?->getContent() ?? $this->renderer->starter($type, $channel),
        ], [
            'csrf_token_id' => sprintf('billing_template_%s_%s_%s_%s', $companyId->toBase58(), $type->value, $channel->value, $id?->toBase58()),
            'validation_groups' => '' === $preview ? ['Default', 'save'] : ['Default'],
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            ['name' => $name, 'content' => $content] = $form->getData();
            $sample = BillingDocumentType::Invoice === $type ? $this->samples->create() : $this->samples->createQuote();
            $sample->setCompany($company);

            try {
                $body = $this->renderer->render($content, $sample);
                if ('' !== $preview) {
                    $layout = $channel->customLayout();
                    $html = $this->renderView(BillingTemplateChannel::View === $channel ? '@SolidInvoiceCore/Templates/preview.html.twig' : $layout, [
                        $type->value => $sample,
                        'documentTemplate' => $layout,
                        'customBody' => $body,
                    ]);
                    if ('pdf' === $preview && BillingTemplateChannel::Pdf === $channel && $this->pdf->canPrintPdf()) {
                        return new PdfResponse($this->pdf->generate($html), 'preview.pdf');
                    }

                    return $this->json(['html' => $html]);
                }

                if (null === $template) {
                    $template = new BillingTemplate($type, $channel, $name, $content);
                    $template->setCompany($company);
                } else {
                    $template->edit($name, $content);
                }

                $this->templates->save($template);
                $this->addFlash('success', 'billing_template.saved');

                return $this->redirectToRoute('_billing_templates');
            } catch (TwigError $error) {
                $form->get('content')->addError(new FormError($this->translator->trans('billing_template.error.invalid', [
                    '%line%' => max(1, $error->getTemplateLine()),
                    '%message%' => $error->getRawMessage(),
                ])));
            }
        }

        if ('' !== $preview) {
            $errors = $form->getErrors(true);

            return $this->json(['error' => $errors->count() > 0 ? $errors->current()->getMessage() : $this->translator->trans('billing_template.error.preview')], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->render('@SolidInvoiceCore/BillingTemplate/edit.html.twig', [
            'form' => $form,
            'type' => $type,
            'channel' => $channel,
            'template' => $template,
            'canPrint' => $this->pdf->canPrintPdf(),
        ]);
    }
}
