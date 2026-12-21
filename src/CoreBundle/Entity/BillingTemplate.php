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

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use SolidInvoice\CoreBundle\Repository\BillingTemplateRepository;
use SolidInvoice\CoreBundle\Templates\BillingDocumentType;
use SolidInvoice\CoreBundle\Templates\BillingTemplateChannel;
use SolidInvoice\CoreBundle\Traits\Entity\CompanyAware;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity(repositoryClass: BillingTemplateRepository::class)]
#[ORM\Table(name: self::TABLE_NAME)]
#[ORM\UniqueConstraint(name: 'uniq_billing_template_active', columns: ['document_type', 'channel', 'active'])]
class BillingTemplate implements TenantAwareInterface
{
    use CompanyAware;

    final public const string TABLE_NAME = 'billing_templates';

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private ?Ulid $id = null;

    #[Gedmo\Timestampable(on: 'create')]
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $created;

    #[Gedmo\Timestampable(on: 'update')]
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $updated;

    // NULL allows any number of drafts; the unique index permits only one active template.
    #[ORM\Column(nullable: true)]
    private ?bool $active = null;

    public function __construct(
        #[ORM\Column(name: 'document_type', length: 16, enumType: BillingDocumentType::class)]
        private BillingDocumentType $documentType,
        #[ORM\Column(length: 16, enumType: BillingTemplateChannel::class)]
        private BillingTemplateChannel $channel,
        #[ORM\Column(length: 100)]
        private string $name,
        #[ORM\Column(type: Types::TEXT)]
        private string $content,
    ) {
    }

    public function getId(): ?Ulid
    {
        return $this->id;
    }

    public function getCreated(): DateTimeImmutable
    {
        return $this->created;
    }

    public function getUpdated(): DateTimeImmutable
    {
        return $this->updated;
    }

    public function getDocumentType(): BillingDocumentType
    {
        return $this->documentType;
    }

    public function getChannel(): BillingTemplateChannel
    {
        return $this->channel;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function edit(string $name, string $content): void
    {
        $this->name = $name;
        $this->content = $content;
    }

    public function isActive(): bool
    {
        return true === $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active ?: null;
    }
}
