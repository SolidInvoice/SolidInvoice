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
use SolidInvoice\CoreBundle\Templates\BillingDocumentType;
use SolidInvoice\CoreBundle\Templates\BillingTemplateChannel;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(BillingTemplateVoter::MANAGE)]
final readonly class Index
{
    public function __construct(
        private BillingTemplateRepository $templates
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[Template('@SolidInvoiceCore/BillingTemplate/index.html.twig')]
    public function __invoke(): array
    {
        $grouped = [];
        foreach ($this->templates->findBy([], ['name' => 'ASC']) as $template) {
            $grouped[$template->getDocumentType()->value][$template->getChannel()->value][] = $template;
        }

        return [
            'types' => BillingDocumentType::cases(),
            'channels' => BillingTemplateChannel::cases(),
            'templates' => $grouped,
        ];
    }
}
