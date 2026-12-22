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

use SolidInvoice\CoreBundle\Security\BillingTemplateVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(BillingTemplateVoter::MANAGE)]
final class Index extends AbstractController
{
    public function __invoke(): RedirectResponse
    {
        return $this->redirectToRoute('_settings', ['section' => 'design']);
    }
}
