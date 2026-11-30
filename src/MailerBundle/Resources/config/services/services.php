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

use SolidInvoice\MailerBundle\SolidInvoiceMailerBundle;
use SolidInvoice\MailerBundle\Transport\MailkubeTransportFactory;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use function Symfony\Component\DependencyInjection\Loader\Configurator\env;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $containerConfigurator): void {
    $services = $containerConfigurator->services();

    $services
        ->defaults()
        ->autoconfigure()
        ->autowire()
        ->private()
    ;

    $services
        ->load(SolidInvoiceMailerBundle::NAMESPACE . '\\', dirname(__DIR__, 3))
        ->exclude(dirname(__DIR__, 3) . '/{DependencyInjection,Entity,Resources,Tests}');

    // FrameworkBundle autoconfigures no mailer transport factory; these are the arguments and
    // tags it gives its own (mailer_transports.php).
    $services
        ->get(MailkubeTransportFactory::class)
        ->args([
            service('event_dispatcher'),
            service('http_client')->ignoreOnInvalid(),
            service('logger')->ignoreOnInvalid(),
            env('SOLIDINVOICE_MAILKUBE_USER_AGENT'),
        ])
        ->tag('mailer.transport_factory')
        ->tag('monolog.logger', ['channel' => 'mailer']);
};
