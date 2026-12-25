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

namespace SolidInvoice\CoreBundle;

use Locale;
use Override;
use SolidInvoice\CoreBundle\DependencyInjection\Compiler\SubscriberResolverPass;
use SolidInvoice\CoreBundle\Search\ResultFormatterInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

final class SolidInvoiceCoreBundle extends Bundle
{
    public const string VERSION = '3.2.0-dev';

    public const string APP_NAME = 'SolidInvoice';

    public const string NAMESPACE = __NAMESPACE__;

    /**
     * Requests set PHP's locale from the request; console commands and queue workers have none, and
     * would write English dates into a German reminder email.
     */
    #[Override]
    public function boot(): void
    {
        Locale::setDefault((string) $this->container?->getParameter('kernel.default_locale'));
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new SubscriberResolverPass());

        $container->registerForAutoconfiguration(ResultFormatterInterface::class)
            ->addTag('solidinvoice.search.result_formatter');
    }
}
