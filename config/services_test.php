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

use PHPUnit\Framework\TestCase;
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
use SolidWorx\Platform\PlatformBundle\Security\SignedPayloadVerifier;
use SolidWorx\Platform\SaasBundle\Feature\FeatureConfigRegistry;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpClient\MockHttpClient;
use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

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

    // The remote notification feed is off in tests (phpunit.xml.dist). The sync test uses this second synchronizer:
    // enabled, fed by a mock HTTP client and trusting the test key, with the real facts and filters of the app mode.
    // New ids, so the bundle's own services stay authoritative.
    if (class_exists(TestCase::class)) {
        // Fresh defaults: the $projectDir binding above would be reported unused by these services.
        $services = $containerConfigurator->services();
        $services->defaults()->autowire()->autoconfigure()->public();
        $services->set('test.notification.http_client', MockHttpClient::class);
        $services->set('test.notification.feed_synchronizer', FeedSynchronizer::class)
            ->arg('$enabled', true)
            ->arg('$feedClient', inline_service(FeedClient::class)
                ->arg('$httpClient', service('test.notification.http_client'))
                ->arg('$verifier', inline_service(SignedPayloadVerifier::class)->arg('$publicKeys', [TestLicenseKeys::KID => TestLicenseKeys::PUBLIC_KEY]))
                ->arg('$url', param('solidworx_platform.notification.remote.url'))
                ->arg('$appId', param('solidworx_platform.notification.remote.app_id'))
                ->arg('$installId', param('solidworx_platform.notification.remote.install_id')));
    }

    // TestLicenseKeys' secret key is public, so trusting it must never be one APP_ENV=test away on a real
    // install: release builds are installed with --no-dev and have no PHPUnit.
    if ($container->getParameter('app_mode') !== 'saas' && class_exists(TestCase::class)) {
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
