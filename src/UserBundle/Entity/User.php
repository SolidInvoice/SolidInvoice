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

namespace SolidInvoice\UserBundle\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Override;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Entity\CompanyUser;
use SolidInvoice\CoreBundle\Export\Attribute\ExportIgnore;
use SolidInvoice\CoreBundle\Traits\Entity\TimeStampable;
use SolidInvoice\UserBundle\Enum\SignupMethod;
use SolidInvoice\UserBundle\Repository\UserRepository;
use SolidWorx\Platform\SaasBundle\Trial\TrialUserInterface;
use function strcasecmp;

#[ORM\Table(name: User::TABLE_NAME)]
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ExportIgnore]
class User extends \SolidWorx\Platform\PlatformBundle\Model\User implements TrialUserInterface
{
    final public const string TABLE_NAME = 'users';

    use TimeStampable;

    /**
     * @var Collection<int, ApiToken>
     */
    #[ORM\OneToMany(targetEntity: ApiToken::class, mappedBy: 'user', cascade: ['persist', 'remove'], fetch: 'EXTRA_LAZY', orphanRemoval: true)]
    private Collection $apiTokens;

    /**
     * @var Collection<int, CompanyUser>
     */
    #[ORM\OneToMany(targetEntity: CompanyUser::class, mappedBy: 'user', cascade: ['persist'], orphanRemoval: true)]
    private Collection $memberships;

    #[ORM\Column(name: 'signup_method', type: Types::STRING, length: 20, nullable: true, enumType: SignupMethod::class)]
    private ?SignupMethod $signupMethod = null;

    /**
     * @deprecated This should not be used anymore. Remove once all usages are gone.
     */
    public ?string $plainPassword = null;

    public function __construct()
    {
        parent::__construct();
        $this->apiTokens = new ArrayCollection();
        $this->memberships = new ArrayCollection();
    }

    /**
     * Ensure the plain-text password is never serialized (e.g. into the session).
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        unset($data['plainPassword']);

        return $data;
    }

    /**
     * A new address has not been proven to belong to the user, also when email verification is turned off.
     */
    #[Override]
    public function setEmail(string $email): static
    {
        if ($this->email !== '' && strcasecmp($this->email, $email) !== 0) {
            $this->setVerified(false);
        }

        return parent::setEmail($email);
    }

    /**
     * @return Collection<int, ApiToken>
     */
    public function getApiTokens(): Collection
    {
        return $this->apiTokens;
    }

    /**
     * @param Collection<int, ApiToken> $apiTokens
     */
    public function setApiTokens(Collection $apiTokens): static
    {
        $this->apiTokens = $apiTokens;

        return $this;
    }

    /**
     * @return Collection<int, Company>
     */
    public function getCompanies(): Collection
    {
        $companies = [];

        foreach ($this->memberships as $membership) {
            $company = $membership->getTenant();

            if ($company instanceof Company) {
                $companies[] = $company;
            }
        }

        return new ArrayCollection($companies);
    }

    public function addCompany(Company $company): static
    {
        if ($this->membershipOf($company) instanceof CompanyUser) {
            return $this;
        }

        $membership = new CompanyUser($this, $company);
        $this->memberships->add($membership);
        $company->getMemberships()->add($membership);

        return $this;
    }

    public function removeCompany(Company $company): static
    {
        $membership = $this->membershipOf($company);

        if ($membership instanceof CompanyUser) {
            $this->memberships->removeElement($membership);
            $company->getMemberships()->removeElement($membership);
        }

        return $this;
    }

    private function membershipOf(Company $company): ?CompanyUser
    {
        foreach ($this->memberships as $membership) {
            if ($membership->getTenant()->getId()->equals($company->getId())) {
                return $membership;
            }
        }

        return null;
    }

    public function getSignupMethod(): ?SignupMethod
    {
        return $this->signupMethod;
    }

    public function setSignupMethod(SignupMethod $signupMethod): static
    {
        $this->signupMethod = $signupMethod;

        return $this;
    }
}
