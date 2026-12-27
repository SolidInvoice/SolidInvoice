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

namespace SolidInvoice\PaymentBundle\Entity;

use const FILTER_VALIDATE_BOOLEAN;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use JsonException;
use Payum\Core\Model\GatewayConfigInterface;
use Payum\Core\Security\CryptedInterface;
use Payum\Core\Security\CypherInterface;
use SolidInvoice\CoreBundle\Export\Attribute\ExportIgnore;
use SolidInvoice\CoreBundle\Traits\Entity\CompanyAware;
use SolidInvoice\CoreBundle\Traits\Entity\TimeStampable;
use SolidInvoice\PaymentBundle\Repository\PaymentMethodRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use Stringable;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints as Assert;
use function array_key_exists;
use function filter_var;
use function json_encode;

#[ORM\Table(name: PaymentMethod::TABLE_NAME)]
#[ORM\Entity(repositoryClass: PaymentMethodRepository::class)]
#[UniqueEntity('gatewayName')]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
    ],
    normalizationContext: [
        'groups' => ['payment_method_api:read'],
        AbstractObjectNormalizer::SKIP_NULL_VALUES => false,
    ],
    graphQlOperations: [],
)]
#[ORM\AssociationOverrides([new ORM\AssociationOverride(name: 'tenant', inversedBy: 'paymentMethods')])]
class PaymentMethod implements GatewayConfigInterface, Stringable, CryptedInterface, TenantAwareInterface
{
    final public const string TABLE_NAME = 'payment_methods';

    final public const string FACTORY_OFFLINE = 'offline';

    use TimeStampable;
    use CompanyAware;

    #[ORM\Column(name: 'id', type: UlidType::NAME)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private ?Ulid $id = null;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 125)]
    #[Assert\NotBlank]
    #[Groups(['payment_method_api:read', 'payment_api:read'])]
    private ?string $name = null;

    #[ORM\Column(name: 'gateway_name', type: Types::STRING, length: 125)]
    #[Groups(['payment_method_api:read', 'payment_api:read'])]
    private ?string $gatewayName = null;

    #[ORM\Column(name: 'factory', type: Types::STRING, length: 125)]
    #[Groups(['payment_method_api:read'])]
    private ?string $factoryName = null;

    /**
     * @var array<string, string|true>
     */
    #[ORM\Column(name: 'config', type: Types::JSON)]
    #[ExportIgnore]
    #[Ignore]
    private array $config = [];

    /**
     * @var array<string, string|true>
     */
    private array $decryptedConfig = [];

    #[ORM\Column(name: 'internal', type: Types::BOOLEAN, nullable: true)]
    #[Groups(['payment_method_api:read'])]
    private bool $internal = false;

    #[ORM\Column(name: 'enabled', type: Types::BOOLEAN, nullable: true)]
    #[Groups(['payment_method_api:read'])]
    private bool $enabled;

    /**
     * @var Collection<int, Payment>
     */
    #[ORM\OneToMany(targetEntity: Payment::class, mappedBy: 'method', cascade: ['persist'])]
    #[Ignore]
    private Collection $payments;

    public function __construct()
    {
        $this->payments = new ArrayCollection();
        $this->disable();
    }

    public function getId(): ?Ulid
    {
        return $this->id;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getGatewayName(): ?string
    {
        return $this->gatewayName;
    }

    /**
     * @param string $gatewayName
     */
    public function setGatewayName($gatewayName): self
    {
        $this->gatewayName = $gatewayName;

        return $this;
    }

    /**
     * @param array<string, string> $config
     */
    public function setConfig(array $config): self
    {
        // Preserve existing password values if new values are empty
        foreach ($config as $key => $value) {
            if ($value === '' && isset($this->decryptedConfig[$key]) && $this->decryptedConfig[$key] !== '') {
                // Keep the existing value for empty fields (likely passwords)
                $config[$key] = $this->decryptedConfig[$key];
            }
        }

        $this->config = $config;
        $this->decryptedConfig = $config;

        return $this;
    }

    /**
     * @return ?array<string, string|null>
     */
    public function getConfig(): ?array
    {
        $config = $this->config;

        if (array_key_exists('encrypted', $config) && $config['encrypted'] === true) {
            if (array_key_exists('sandbox', $this->decryptedConfig)) {
                $this->decryptedConfig['sandbox'] = filter_var($this->decryptedConfig['sandbox'], FILTER_VALIDATE_BOOLEAN);
            }

            return $this->decryptedConfig;
        }

        if (array_key_exists('sandbox', $config)) {
            $config['sandbox'] = filter_var($config['sandbox'], FILTER_VALIDATE_BOOLEAN);
        }

        return $config;
    }

    public function isInternal(): bool
    {
        return $this->internal;
    }

    public function setInternal(bool $internal): self
    {
        $this->internal = $internal;

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): self
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function enable(): self
    {
        $this->enabled = true;

        return $this;
    }

    public function disable(): self
    {
        $this->enabled = false;

        return $this;
    }

    public function addPayment(Payment $payment): self
    {
        $this->payments->add($payment);

        return $this;
    }

    public function removePayment(Payment $payment): self
    {
        $this->payments->removeElement($payment);

        return $this;
    }

    /**
     * @return Collection<int, Payment>
     */
    public function getPayments(): Collection
    {
        return $this->payments;
    }

    public function getFactoryName(): ?string
    {
        return $this->factoryName;
    }

    /**
     * @param string $name
     */
    public function setFactoryName($name): self
    {
        $this->factoryName = $name;

        return $this;
    }

    public function isOffline(): bool
    {
        return self::FACTORY_OFFLINE === $this->factoryName;
    }

    /**
     * Charged through a gateway, rather than recorded by hand as offline and internal methods are.
     */
    #[Groups(['payment_method_api:read'])]
    public function isOnline(): bool
    {
        return ! $this->isOffline() && ! $this->internal;
    }

    public function __toString(): string
    {
        return (string) $this->name;
    }

    /**
     * @throws JsonException
     */
    public function decrypt(CypherInterface $cypher): void
    {
        if (($this->config['encrypted'] ?? false) !== true) {
            // Saved before the config was encrypted: without this, encrypt() would store an empty config.
            $this->decryptedConfig = $this->config;

            return;
        }

        $this->decryptedConfig = json_decode($cypher->decrypt($this->config['payload']), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @throws JsonException
     */
    public function encrypt(CypherInterface $cypher): void
    {
        if ($this->decryptedConfig === []) {
            $this->config = [];
        } else {
            $this->config = ['encrypted' => true, 'payload' => $cypher->encrypt(json_encode($this->decryptedConfig, JSON_THROW_ON_ERROR))];
        }
    }
}
