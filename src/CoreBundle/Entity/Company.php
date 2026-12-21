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

namespace SolidInvoice\CoreBundle\Entity;

use const PHP_URL_HOST;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use Override;
use SolidInvoice\ClientBundle\Entity\Address;
use SolidInvoice\ClientBundle\Entity\Client;
use SolidInvoice\ClientBundle\Entity\Contact;
use SolidInvoice\ClientBundle\Entity\Credit;
use SolidInvoice\CoreBundle\Repository\CompanyRepository;
use SolidInvoice\CoreBundle\Validator\Constraints\CompanyName;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\InvoiceBundle\Entity\InvoiceReminder;
use SolidInvoice\InvoiceBundle\Entity\Line as InvoieLine;
use SolidInvoice\InvoiceBundle\Entity\RecurringInvoice;
use SolidInvoice\NotificationBundle\Entity\TransportSetting;
use SolidInvoice\NotificationBundle\Entity\UserNotification;
use SolidInvoice\PaymentBundle\Entity\Payment;
use SolidInvoice\PaymentBundle\Entity\PaymentMethod;
use SolidInvoice\QuoteBundle\Entity\Line as QuoteLine;
use SolidInvoice\QuoteBundle\Entity\Quote;
use SolidInvoice\SettingsBundle\Entity\Setting;
use SolidInvoice\TaxBundle\Entity\Tax;
use SolidInvoice\UserBundle\Entity\ApiToken;
use SolidInvoice\UserBundle\Entity\ApiTokenHistory;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Entity\UserInvitation;
use SolidWorx\Platform\PlatformBundle\Feature\SubscribableInterface;
use SolidWorx\Platform\PlatformBundle\Model\Tenant;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints as Assert;
use function function_exists;
use function idn_to_ascii;
use function is_string;
use function parse_url;
use function preg_replace;
use function rtrim;
use function str_contains;
use function strtolower;
use function trim;

/**
 * The tenant: every tenant-aware entity belongs to one company.
 *
 * The platform's tenant model is mapped onto the existing `companies` columns, so the schema did
 * not change: its domain is `custom_domain`, its creation time `created`, and its creator `owner_id`.
 */
#[ORM\Table(name: Company::TABLE_NAME)]
#[ORM\Entity(repositoryClass: CompanyRepository::class)]
#[ORM\AttributeOverrides([
    new ORM\AttributeOverride(name: 'domain', column: new ORM\Column(name: 'custom_domain', type: Types::STRING, length: 253, unique: true, nullable: true)),
    new ORM\AttributeOverride(name: 'createdAt', column: new ORM\Column(name: 'created', type: Types::DATETIME_IMMUTABLE)),
    // The platform's creator id reads the owner relation's column; $owner is what writes it.
    new ORM\AttributeOverride(name: 'createdById', column: new ORM\Column(name: 'owner_id', type: UlidType::NAME, nullable: true, insertable: false, updatable: false)),
])]
#[UniqueEntity(fields: ['domain'], errorPath: 'customDomain', ignoreNull: true)]
class Company extends Tenant implements SubscribableInterface
{
    final public const string TABLE_NAME = 'companies';

    /**
     * @var Collection<int, CompanyUser>
     */
    #[ORM\OneToMany(targetEntity: CompanyUser::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    #[Ignore]
    private Collection $memberships;

    #[Assert\NotBlank()]
    public ?string $currency = '';

    #[ORM\Column(name: 'country', type: Types::STRING, length: 2, nullable: true)]
    #[Assert\Country]
    private ?string $country = null;

    // Only the operator changes this: by hand in the database, or by rejecting a held email
    // (solidinvoice:saas:held-emails). CompanyEnabledFilter then hides it, and everything it owns, everywhere.
    #[ORM\Column(name: 'enabled', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $enabled = true;

    // The creator can manage billing templates while still a member of the company.
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: true, onDelete: 'SET NULL')]
    #[Ignore]
    private ?User $owner = null;

    // Related entities: Only added here to enable orphan removal
    /**
     * @var Collection<int, ApiTokenHistory>
     */
    #[ORM\OneToMany(targetEntity: ApiTokenHistory::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $apiTokenHistories;

    /**
     * @var Collection<int, Tax>
     */
    #[ORM\OneToMany(targetEntity: Tax::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $taxes;

    /**
     * @var Collection<int, Address>
     */
    #[ORM\OneToMany(targetEntity: Address::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $addresses;

    /**
     * @var Collection<int, Client>
     */
    #[ORM\OneToMany(targetEntity: Client::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $clients;

    /**
     * @var Collection<int, Contact>
     */
    #[ORM\OneToMany(targetEntity: Contact::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $contacts;

    /**
     * @var Collection<int, Credit>
     */
    #[ORM\OneToMany(targetEntity: Credit::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $credit;

    /**
     * @var Collection<int, UserInvitation>
     */
    #[ORM\OneToMany(targetEntity: UserInvitation::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $userInvitations;

    /**
     * @var Collection<int, ApiToken>
     */
    #[ORM\OneToMany(targetEntity: ApiToken::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $apiTokens;

    /**
     * @var Collection<int, Setting>
     */
    #[ORM\OneToMany(targetEntity: Setting::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $settings;

    /**
     * @var Collection<int, Quote>
     */
    #[ORM\OneToMany(targetEntity: Quote::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $quotes;

    /**
     * @var Collection<int, QuoteLine>
     */
    #[ORM\OneToMany(targetEntity: QuoteLine::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $quoteLines;

    /**
     * @var Collection<int, PaymentMethod>
     */
    #[ORM\OneToMany(targetEntity: PaymentMethod::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $paymentMethods;

    /**
     * @var Collection<int, Payment>
     */
    #[ORM\OneToMany(targetEntity: Payment::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $payments;

    /**
     * @var Collection<int, UserNotification>
     */
    #[ORM\OneToMany(targetEntity: UserNotification::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $userNotifications;

    /**
     * @var Collection<int, TransportSetting>
     */
    #[ORM\OneToMany(targetEntity: TransportSetting::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $transportSettings;

    /**
     * @var Collection<int, Invoice>
     */
    #[ORM\OneToMany(targetEntity: Invoice::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $invoices;

    /**
     * @var Collection<int, RecurringInvoice>
     */
    #[ORM\OneToMany(targetEntity: RecurringInvoice::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $recurringInvoices;

    /**
     * @var Collection<int, InvoieLine>
     */
    #[ORM\OneToMany(targetEntity: InvoieLine::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $invoiceLines;

    /**
     * @var Collection<int, InvoiceReminder>
     */
    #[ORM\OneToMany(targetEntity: InvoiceReminder::class, mappedBy: 'tenant', cascade: ['persist'], orphanRemoval: true)]
    public Collection $invoiceReminders;

    #[Gedmo\Timestampable(on: 'update')]
    #[ORM\Column(name: 'updated', type: Types::DATETIME_IMMUTABLE)]
    #[Ignore]
    private DateTimeImmutable $updated;

    public function __construct(string $name = '')
    {
        parent::__construct($name);

        $this->id = new Ulid();
        $this->updated = $this->createdAt;
        $this->memberships = new ArrayCollection();
        $this->apiTokenHistories = new ArrayCollection();
        $this->taxes = new ArrayCollection();
        $this->addresses = new ArrayCollection();
        $this->clients = new ArrayCollection();
        $this->contacts = new ArrayCollection();
        $this->credit = new ArrayCollection();
        $this->userInvitations = new ArrayCollection();
        $this->apiTokens = new ArrayCollection();
        $this->settings = new ArrayCollection();
        $this->quotes = new ArrayCollection();
        $this->quoteLines = new ArrayCollection();
        $this->paymentMethods = new ArrayCollection();
        $this->payments = new ArrayCollection();
        $this->userNotifications = new ArrayCollection();
        $this->transportSettings = new ArrayCollection();
        $this->invoices = new ArrayCollection();
        $this->recurringInvoices = new ArrayCollection();
        $this->invoiceLines = new ArrayCollection();
        $this->invoiceReminders = new ArrayCollection();
    }

    #[Override]
    #[CompanyName]
    public function getName(): string
    {
        return $this->name;
    }

    public function getCreated(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreated(DateTimeInterface $created): self
    {
        $this->createdAt = DateTimeImmutable::createFromInterface($created);

        return $this;
    }

    public function getUpdated(): DateTimeImmutable
    {
        return $this->updated;
    }

    /**
     * @return Collection<int, User>
     */
    public function getUsers(): Collection
    {
        $users = [];

        foreach ($this->memberships as $membership) {
            $user = $membership->getUser();

            if ($user instanceof User) {
                $users[] = $user;
            }
        }

        return new ArrayCollection($users);
    }

    public function addUser(User $user): self
    {
        $user->addCompany($this);

        return $this;
    }

    public function removeUser(User $user): self
    {
        $user->removeCompany($this);

        return $this;
    }

    /**
     * @internal Kept in step by {@see User::addCompany()} and {@see User::removeCompany()}.
     *
     * @return Collection<int, CompanyUser>
     */
    public function getMemberships(): Collection
    {
        return $this->memberships;
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    public function setOwner(?User $owner): self
    {
        $this->owner = $owner;
        $this->createdById = $owner?->getId();

        return $this;
    }

    public function getCountry(): ?string
    {
        return $this->country;
    }

    public function setCountry(?string $country): self
    {
        $this->country = $country;

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function disable(): self
    {
        $this->enabled = false;

        return $this;
    }

    #[Assert\Length(max: 253)]
    #[Assert\Hostname(requireTld: true)]
    public function getCustomDomain(): ?string
    {
        return $this->getDomain();
    }

    public function setCustomDomain(?string $customDomain): self
    {
        $this->setDomain($customDomain);

        return $this;
    }

    #[Override]
    public function setDomain(?string $domain): static
    {
        $this->domain = self::normalizeCustomDomain($domain);

        return $this;
    }

    public static function normalizeCustomDomain(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (str_contains($value, '://')) {
            $host = parse_url($value, PHP_URL_HOST);
            if (is_string($host) && $host !== '') {
                $value = $host;
            }
        }

        // strip path / query / fragment if any leaked in
        $value = preg_replace('~[/?#].*$~', '', $value) ?? $value;
        $value = preg_replace('~:\d+$~', '', $value) ?? $value;
        $value = rtrim($value, '.');
        $value = strtolower($value);

        if (function_exists('idn_to_ascii')) {
            $ascii = idn_to_ascii($value);
            if (is_string($ascii) && $ascii !== '') {
                $value = $ascii;
            }
        }

        return $value === '' ? null : $value;
    }
}
