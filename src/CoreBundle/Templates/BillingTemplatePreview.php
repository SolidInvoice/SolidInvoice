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

namespace SolidInvoice\CoreBundle\Templates;

use SolidInvoice\CoreBundle\Entity\BillingTemplate;
use Twig\Environment;

final readonly class BillingTemplatePreview
{
    public function __construct(
        private PreviewInvoiceFactory $samples,
        private BillingTemplateRenderer $renderer,
        private Environment $twig,
    ) {
    }

    public function render(BillingTemplate $template, bool $forPdf = false): string
    {
        $type = $template->getDocumentType();
        $channel = $template->getChannel();
        $sample = BillingDocumentType::Invoice === $type ? $this->samples->create() : $this->samples->createQuote();
        $sample->setCompany($template->getCompany());

        return $this->twig->render(BillingTemplateChannel::View === $channel ? '@SolidInvoiceCore/Templates/preview.html.twig' : $channel->customLayout(), [
            $type->value => $sample,
            'documentTemplate' => $channel->customLayout(),
            'customBody' => $this->renderer->render($template->getContent(), $sample),
            'browserPreview' => ! $forPdf,
        ]);
    }
}
