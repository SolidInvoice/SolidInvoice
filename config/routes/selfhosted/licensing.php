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

use SolidInvoice\CoreBundle\Action\UnlockTemplateAction;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routingConfigurator): void {
    $routingConfigurator->import('@SolidWorxPlatformLicensingBundle/Resources/config/routing.php');

    $routingConfigurator
        ->add('_template_unlock', '/settings/templates/{slug}/unlock')
        ->controller(UnlockTemplateAction::class)
        ->requirements(['slug' => '[a-z0-9-_]+'])
        ->methods(['GET']);
};
