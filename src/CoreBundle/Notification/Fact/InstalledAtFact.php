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

namespace SolidInvoice\CoreBundle\Notification\Fact;

use DateTimeImmutable;
use DateTimeInterface;
use Override;
use SolidWorx\Platform\NotificationBundle\Fact\InstallFactProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * When SolidInvoice was installed, so the feed's first sync sends a new install only what was published since.
 * @see \SolidInvoice\CoreBundle\Tests\Notification\Fact\InstalledAtFactTest
 */
final readonly class InstalledAtFact implements InstallFactProviderInterface
{
    public function __construct(
        // The ATOM date the installer writes; not "$installed", which CoreBundle binds without a default.
        #[Autowire(env: 'default::SOLIDINVOICE_INSTALLED')]
        private ?string $installedAt,
    ) {
    }

    #[Override]
    public function provide(): array
    {
        if ($this->installedAt === null || $this->installedAt === '') {
            return [];
        }

        $date = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $this->installedAt);

        return $date === false ? [] : ['installed_at' => (string) $date->getTimestamp()];
    }
}
