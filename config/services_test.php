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

use SolidInvoice\CoreBundle\Feature\UpgradePromptProvider;
use SolidInvoice\CoreBundle\Tests\Licensing\TestLicenseKeys;
use SolidInvoice\SaasBundle\Feature\RequiredPlanLabelProvider;
use SolidInvoice\SaasBundle\Form\Extension\FeatureRestrictedExtension as SaasFeatureRestrictedExtension;
use SolidWorx\Platform\LicensingBundle\Client\LicensingClient;
use SolidWorx\Platform\LicensingBundle\Token\TokenVerifier;
use SolidWorx\Platform\NotificationBundle\Remote\FeedClient;
use SolidWorx\Platform\NotificationBundle\Remote\FeedSynchronizer;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Platform\PlatformBundle\Feature\SubscriberResolver;
use SolidWorx\Platform\SaasBundle\Feature\FeatureConfigRegistry;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\MockHttpClient;

return static function (ContainerConfigurator $containerConfigurator, ContainerBuilder $container): void {
    $parameters = $containerConfigurator->parameters();

    $parameters->set('env(database_name)', 'solidinvoice_test');

    $services = $containerConfigurator->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure()
        ->public()
        ->bind('$projectDir', '%kernel.project_dir%');

    // Expose wiring-contract aliases publicly so functional smoke tests can
    // assert the correct concrete implementation is resolved.
    $services->alias('test.' . FeatureGate::class, FeatureGate::class);
    $services->alias('test.' . SubscriberResolver::class, SubscriberResolver::class);
    $services->alias('test.' . UpgradePromptProvider::class, UpgradePromptProvider::class);
    $services->alias('test.state_machine.invoice', 'state_machine.invoice');

    // FeatureConfigRegistry is registered by SaasBundle, which is only loaded
    // when the app mode is 'saas'. Mirror the same gate from bundles.php so
    // the alias is only declared when the underlying service exists.
    if ($container->getParameter('app_mode') === 'saas') {
        $services->alias('test.' . FeatureConfigRegistry::class, FeatureConfigRegistry::class);
        $services->alias('test.' . RequiredPlanLabelProvider::class, RequiredPlanLabelProvider::class);
        $services->alias('test.' . SaasFeatureRestrictedExtension::class, SaasFeatureRestrictedExtension::class);
    }

    // The notification feed is always on; in tests its client answers from this mock and trusts the test key.
    // Fresh defaults: the $projectDir binding above would be reported unused by these services.
    $services = $containerConfigurator->services();
    $services->defaults()->public();
    $services->set('test.notification.http_client', MockHttpClient::class);
    $services->alias('test.' . FeedSynchronizer::class, FeedSynchronizer::class);

    $container->addCompilerPass(new class() implements CompilerPassInterface {
        public function process(ContainerBuilder $container): void
        {
            $container->getDefinition(FeedClient::class)->setArgument('$httpClient', new Reference('test.notification.http_client'));
            $container->getDefinition('solidworx_platform.notification.payload_verifier')->setArgument('$publicKeys', [
                TestLicenseKeys::KID => TestLicenseKeys::PUBLIC_KEY,
            ]);
        }
    });

    if ($container->getParameter('app_mode') !== 'saas') {
        // The licensing bundle's extension defines these services; a pass changes only the
        // arguments under test, so the rest of the bundle's wiring stays authoritative.
        $container->addCompilerPass(new class() implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                $container->getDefinition(TokenVerifier::class)->setArgument('$publicKeys', [
                    TestLicenseKeys::KID => TestLicenseKeys::PUBLIC_KEY,
                ]);
                $container->getDefinition(LicensingClient::class)->setArgument('$serviceUrl', 'http://licensing.test');
            }
        });
    }
};
