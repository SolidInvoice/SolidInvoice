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

namespace SolidInvoice\CoreBundle\Action;

use SolidInvoice\CoreBundle\Company\CompanySelectorInterface;
use SolidInvoice\CoreBundle\Repository\CompanyRepository;
use SolidInvoice\CoreBundle\Templates\BillingTemplateRegistry;
use SolidInvoice\CoreBundle\Templates\BillingTemplateResolver;
use SolidWorx\Platform\LicensingBundle\Entitlements;
use SolidWorx\Platform\LicensingBundle\ProductCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Ulid;
use function array_key_exists;

/**
 * Confirmation step before buying a design template (self-hosted only: registered from
 * config/packages/selfhosted/licensing.php). The licence is per company and permanent, so the
 * page names the company; the buy needs its own CSRF form, which the settings form cannot nest.
 *
 * @see \SolidInvoice\CoreBundle\Tests\Functional\Licensing\UnlockTemplateTest
 */
#[IsGranted('ROLE_USER')]
final class UnlockTemplateAction extends AbstractController
{
    public function __construct(
        private readonly BillingTemplateRegistry $registry,
        private readonly CompanySelectorInterface $companySelector,
        private readonly CompanyRepository $companyRepository,
        private readonly Entitlements $entitlements,
        private readonly ProductCatalog $catalog,
    ) {
    }

    public function __invoke(string $slug): Response
    {
        $companyId = $this->companySelector->getCompany();
        $company = $companyId instanceof Ulid ? $this->companyRepository->find($companyId) : null;

        if (null === $company || ! array_key_exists($slug, $this->registry->getChoices())) {
            throw new NotFoundHttpException('Unknown template.');
        }

        $entitlement = BillingTemplateResolver::entitlement($slug);
        $designSettings = $this->generateUrl('_settings', ['section' => 'design']);

        if ($this->entitlements->hasFor($entitlement, $companyId->toString())) {
            $this->addFlash('info', 'flash.template_already_unlocked');

            return $this->redirect($designSettings);
        }

        return $this->render('@SolidInvoiceCore/Templates/unlock.html.twig', [
            'slug' => $slug,
            'name' => $this->registry->getChoices()[$slug],
            'company' => $company,
            'offer' => $this->catalog->offerFor($entitlement),
            'entitlement' => $entitlement,
            'return_to' => $designSettings,
        ]);
    }
}
