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

namespace SolidInvoice\SettingsBundle\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Serializable;
use SolidInvoice\CoreBundle\Traits\Entity\CompanyAware;
use SolidInvoice\SettingsBundle\Repository\SettingsRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use Stringable;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\Attribute\Encrypted;
use Symfony\Component\Uid\Ulid;
use function in_array;

#[ORM\Table(name: Setting::TABLE_NAME)]
#[ORM\UniqueConstraint(columns: ['setting_key', 'company_id'])]
#[ORM\Entity(repositoryClass: SettingsRepository::class)]
#[ORM\AssociationOverrides([new ORM\AssociationOverride(name: 'tenant', inversedBy: 'settings')])]
#[UniqueEntity(fields: ['company_id', 'key'])]
class Setting implements Stringable, Serializable, TenantAwareInterface
{
    final public const string TABLE_NAME = 'app_config';

    /**
     * Settings whose value is a secret (credentials), stored encrypted in secret_value instead of setting_value.
     */
    final public const array SECRET_KEYS = ['email/sending_options/provider'];

    use CompanyAware;

    #[ORM\Column(name: 'id', type: UlidType::NAME)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private ?Ulid $id = null;

    #[ORM\Column(name: 'setting_key', type: Types::STRING, length: 125)]
    protected ?string $key = null;

    #[ORM\Column(name: 'setting_value', type: Types::TEXT, nullable: true)]
    protected ?string $value = null;

    #[ORM\Column(name: 'secret_value', type: Types::TEXT, nullable: true)]
    #[Encrypted]
    protected ?string $secretValue = null;

    #[ORM\Column(name: 'description', type: Types::TEXT, nullable: true)]
    protected ?string $description = null;

    #[ORM\Column(name: 'field_type', type: Types::STRING)]
    protected ?string $type = null;

    /**
     * @var array<string, mixed>|null
     */
    #[ORM\Column(name: 'form_options', type: Types::JSON, nullable: true)]
    protected ?array $formOptions = null;

    #[ORM\Column(name: 'default_value', type: Types::TEXT, nullable: true)]
    protected ?string $defaultValue = null;

    public function getId(): ?Ulid
    {
        return $this->id;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function setKey(string $key): self
    {
        $this->key = $key;

        return $this;
    }

    public static function isSecret(string $key): bool
    {
        return in_array($key, self::SECRET_KEYS, true);
    }

    /**
     * The field holding this setting's value: "secretValue" for secrets, "value" otherwise.
     */
    public static function valueField(string $key): string
    {
        return self::isSecret($key) ? 'secretValue' : 'value';
    }

    public function getValue(): ?string
    {
        return null !== $this->key && self::isSecret($this->key) ? $this->secretValue : $this->value;
    }

    public function setValue(mixed $value): self
    {
        if (null !== $this->key && self::isSecret($this->key)) {
            $this->secretValue = $value;
        } else {
            $this->value = $value;
        }

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): self
    {
        $this->type = $type;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getFormOptions(): array
    {
        return $this->formOptions ?? [];
    }

    /**
     * @param array<string, mixed>|null $formOptions
     */
    public function setFormOptions(?array $formOptions): self
    {
        $this->formOptions = $formOptions;

        return $this;
    }

    public function getDefaultValue(): ?string
    {
        return $this->defaultValue;
    }

    public function setDefaultValue(?string $defaultValue): self
    {
        $this->defaultValue = $defaultValue;

        return $this;
    }

    public function __toString(): string
    {
        return (string) $this->getValue();
    }

    /**
     * @return array<int, Ulid|string|array<string, mixed>|null>
     */
    public function __serialize(): array
    {
        return [
            $this->id,
            $this->key,
            $this->getValue(),
            $this->description,
            $this->type,
            $this->formOptions,
            $this->defaultValue,
        ];
    }

    /**
     * @param array{0: Ulid|null, 1: string|null, 2: string|null, 3: string|null, 4: string|null, 5: array<string, mixed>|null, 6: string|null} $data
     */
    public function __unserialize(array $data): void
    {
        [
            $this->id,
            $this->key,
            $value,
            $this->description,
            $this->type,
            $this->formOptions,
            $this->defaultValue,
        ] = $data;

        $this->setValue($value);
    }

    public function serialize(): string
    {
        return serialize($this->__serialize());
    }

    public function unserialize(string $data): void
    {
        $this->__unserialize(unserialize($data));
    }
}
