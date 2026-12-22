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

use SolidInvoice\CoreBundle\Action\BillingTemplate\Change;
use SolidInvoice\CoreBundle\Action\BillingTemplate\Edit;
use SolidInvoice\CoreBundle\Action\BillingTemplate\Index;
use SolidInvoice\CoreBundle\Action\BillingTemplate\Preview;
use SolidInvoice\CoreBundle\Action\DeleteCompany;
use SolidInvoice\CoreBundle\Action\MessengerMonitorController;
use SolidInvoice\CoreBundle\Action\Search;
use SolidInvoice\CoreBundle\Action\SearchSuggestions;
use SolidInvoice\CoreBundle\Action\TemplatePreviewAction;
use SolidInvoice\CoreBundle\Action\ViewBilling;
use SolidInvoice\CoreBundle\Export\Action\DownloadExport;
use SolidInvoice\CoreBundle\Export\Action\ListExports;
use SolidInvoice\CoreBundle\Export\Action\RequestExport;
use Symfony\Component\Routing\Controller\RedirectController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

$env = static fn (string $name, string | int $default): string | int => $_ENV[$name] ?? $_SERVER[$name] ?? $default;

return static function (RoutingConfigurator $routingConfigurator) use ($env): void {
    $routingConfigurator
        ->add('_home', '/')
        ->controller([RedirectController::class, 'redirectAction'])
        ->defaults(
            [
                'route' => '_dashboard',
                'permanent' => true,
            ]
        );

    $routingConfigurator
        ->add('_view_quote_external', '/view/quote/{uuid}.{_format}')
        ->controller([ViewBilling::class, 'quoteAction'])
        ->defaults(['_format' => 'html'])
        ->requirements(['uuid' => '[a-zA-Z0-9-]{36}', '_format' => 'html|pdf']);

    $routingConfigurator
        ->add('_view_invoice_external', '/view/invoice/{uuid}.{_format}')
        ->controller([ViewBilling::class, 'invoiceAction'])
        ->defaults(['_format' => 'html'])
        ->requirements(['uuid' => '[a-zA-Z0-9-]{36}', '_format' => 'html|pdf']);

    $routingConfigurator
        ->add('_delete_company', '/delete-company')
        ->controller(DeleteCompany::class)
        ->methods(['POST'])
    ;

    $routingConfigurator
        ->add('_billing_templates', '/settings/billing-templates')
        ->controller(Index::class)
        ->methods(['GET']);

    $routingConfigurator
        ->add('_billing_template_edit', '/settings/billing-templates/{type}/{channel}/edit/{id}')
        ->controller(Edit::class)
        ->defaults(['id' => null])
        ->methods(['GET', 'POST']);

    $routingConfigurator
        ->add('_billing_template_preview', '/settings/billing-templates/{id}/preview')
        ->controller(Preview::class)
        ->methods(['GET']);

    $routingConfigurator
        ->add('_billing_template_change', '/settings/billing-templates/{id}/{operation}')
        ->controller(Change::class)
        ->requirements(['operation' => 'activate|deactivate|delete'])
        ->methods(['POST']);

    $routingConfigurator
        ->add('_template_preview', '/templates/preview/{slug}')
        ->controller(TemplatePreviewAction::class)
        ->requirements(['slug' => '[a-z0-9-_]+'])
        ->methods(['GET']);

    $routingConfigurator
        ->add('_search', '/search')
        ->controller(Search::class)
        ->methods(['GET']);

    $routingConfigurator
        ->add('_search_suggestions', '/search/suggestions')
        ->controller(SearchSuggestions::class)
        ->methods(['GET']);

    $routingConfigurator
        ->add('_export_list', '/profile/exports')
        ->controller(ListExports::class)
        ->methods(['GET']);

    $routingConfigurator
        ->add('_export_request', '/profile/exports')
        ->controller(RequestExport::class)
        ->methods(['POST']);

    $routingConfigurator
        ->add('_export_download', '/profile/exports/{id}/download')
        ->controller(DownloadExport::class)
        ->methods(['GET']);

    if ($host = $env('SOLIDINVOICE_MESSENGER_MONITOR_HOST', '')) {
        $routingConfigurator
            ->import(MessengerMonitorController::class)
            ->prefix('/messenger')
            ->host($host)
        ;
    }
};
