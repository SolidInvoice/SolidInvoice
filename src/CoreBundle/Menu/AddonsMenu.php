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

namespace SolidInvoice\CoreBundle\Menu;

use Knp\Menu\ItemInterface;
use SolidInvoice\CoreBundle\Enum\Menu\MenuPriority;
use SolidWorx\Platform\PlatformBundle\Attributes\Menu\MenuBuilder;

/**
 * Self-hosted only: registered from config/packages/selfhosted/licensing.php, never in SaaS.
 */
final readonly class AddonsMenu
{
    // One below PRIORITY_SYSTEM: equal priorities run in registration order, and this service is
    // registered before MainMenu creates the system section.
    #[MenuBuilder(name: 'sidebar', priority: MenuPriority::PRIORITY_SYSTEM->value - 1)]
    public function sidebar(ItemInterface $menu): void
    {
        $menu->getChild('menu.top.system')?->addChild(
            'addons',
            [
                'label' => 'menu.addons',
                'route' => 'solidworx_licensing_addons',
                'extras' => ['icon' => 'puzzle'],
            ],
        );
    }
}
