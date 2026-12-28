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

namespace SolidInvoice\PaymentBundle\Payum\Security;

use Override;
use Payum\Bundle\PayumBundle\Builder\HttpRequestVerifierBuilder;
use Payum\Bundle\PayumBundle\Security\HttpRequestVerifier;
use Payum\Core\Security\HttpRequestVerifierInterface;
use Payum\Core\Storage\StorageInterface;
use SolidInvoice\CoreBundle\Company\CompanySelectorInterface;
use SolidInvoice\PaymentBundle\Entity\SecurityToken;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\Uid\Ulid;

/**
 * Selects the company of a payment as soon as its link is verified. The link only holds the name of the gateway,
 * which another company can use too, and the payer usually has no company selected, or a different one.
 *
 * @see \SolidInvoice\PaymentBundle\Tests\Functional\PaymentGatewayCompanyTest
 */
#[AsDecorator('payum.http_request_verifier_builder')]
final class CompanyRequestVerifierBuilder extends HttpRequestVerifierBuilder
{
    public function __construct(
        private readonly CompanySelectorInterface $companySelector,
        private readonly TenantManager $tenantManager,
    ) {
    }

    #[Override]
    public function build(StorageInterface $tokenStorage): HttpRequestVerifierInterface
    {
        return new class($tokenStorage, $this->companySelector, $this->tenantManager) extends HttpRequestVerifier {
            public function __construct(
                StorageInterface $tokenStorage,
                private readonly CompanySelectorInterface $companySelector,
                private readonly TenantManager $tenantManager,
            ) {
                parent::__construct($tokenStorage);
            }

            #[Override]
            public function verify($httpRequest)
            {
                $token = parent::verify($httpRequest);

                // Without the filter, which hides the payment while another company is selected.
                $companyId = $token instanceof SecurityToken
                    ? $this->tenantManager->runWithoutFilter(static fn (): ?Ulid => $token->getPayment()?->getCompany()->getId())
                    : null;

                if ($companyId instanceof Ulid) {
                    $this->companySelector->switchCompany($companyId);
                }

                return $token;
            }
        };
    }
}
