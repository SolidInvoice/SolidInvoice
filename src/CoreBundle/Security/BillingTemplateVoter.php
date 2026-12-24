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

namespace SolidInvoice\CoreBundle\Security;

use SensitiveParameter;
use SolidInvoice\CoreBundle\Company\CompanySelectorInterface;
use SolidInvoice\CoreBundle\Templates\BillingTemplateResolver;
use SolidInvoice\UserBundle\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Uid\Ulid;

/**
 * @extends Voter<string, mixed>
 */
final class BillingTemplateVoter extends Voter
{
    public const string MANAGE = 'MANAGE_BILLING_TEMPLATES';

    public function __construct(
        private readonly CompanySelectorInterface $selector,
        private readonly BillingTemplateResolver $resolver,
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::MANAGE === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, #[SensitiveParameter] TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        $id = $this->selector->getCompany();
        if (! $user instanceof User || ! $id instanceof Ulid) {
            return false;
        }

        foreach ($user->getCompanies() as $company) {
            if ($id->equals($company->getId())) {
                return ($company->getOwner()?->getId()->equals($user->getId()) || $this->accessDecisionManager->decide($token, ['ROLE_ADMIN']))
                    && $this->resolver->canCustomize($company);
            }
        }

        return false;
    }
}
