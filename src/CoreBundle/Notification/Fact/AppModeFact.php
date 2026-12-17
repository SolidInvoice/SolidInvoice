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
 * Tells the notification feed whether this is the hosted service or a self-hosted install.
 * @see \SolidInvoice\CoreBundle\Tests\Notification\Fact\AppModeFactTest
 */
final readonly class AppModeFact implements InstallFactProviderInterface
{
    public function __construct(
        #[Autowire(param: 'app_mode')]
        private string $appMode,
    ) {
    }

    #[Override]
    public function provide(): array
    {
        return ['app_mode' => $this->appMode];
    }
}
