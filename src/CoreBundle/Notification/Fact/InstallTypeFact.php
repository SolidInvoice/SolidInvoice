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

use Override;
use SolidWorx\Platform\NotificationBundle\Fact\InstallFactProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Tells the notification feed how SolidInvoice was installed (e.g. a marketplace image), when the installer said so.
 * Unset sends nothing: the bundle's own `deployment` fact already says docker or bare.
 * @see \SolidInvoice\CoreBundle\Tests\Notification\Fact\InstallTypeFactTest
 */
final readonly class InstallTypeFact implements InstallFactProviderInterface
{
    public function __construct(
        #[Autowire(env: 'SOLIDINVOICE_INSTALL_TYPE')]
        private string $installType,
    ) {
    }

    #[Override]
    public function provide(): array
    {
        return $this->installType === '' ? [] : ['install_type' => $this->installType];
    }
}
