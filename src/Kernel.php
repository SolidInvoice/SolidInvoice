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

namespace SolidInvoice;

use BadMethodCallException;
use Doctrine\DBAL\Types\Type;
use Override;
use SolidInvoice\CoreBundle\Doctrine\Type\ObjectType;
use SolidInvoice\SaasBundle\SolidInvoiceSaasBundle;
use SolidWorx\Platform\LicensingBundle\SolidWorxPlatformLicensingBundle;
use SolidWorx\Platform\PlatformBundle\Kernel as BaseKernel;
use SolidWorx\Platform\SaasBundle\SolidWorxPlatformSaasBundle;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Zenstruck\Messenger\Monitor\ZenstruckMessengerMonitorBundle;
use function preg_replace;

class Kernel extends BaseKernel
{
    public function __construct(
        private readonly AppMode $mode,
        string $environment,
        bool $debug
    ) {
        parent::__construct($environment, $debug);
    }

    #[Override]
    public function boot(): void
    {
        if ($this->debug) {
            $fs = new Filesystem();
            $appModePath = $this->getCacheDir() . '/' . $this->getContainerClass() . '.app_mode';
            if (! $fs->exists($appModePath)) {
                $fs->dumpFile($appModePath, $this->mode->value);
            }

            if ($fs->readFile($appModePath) !== $this->mode->value) {
                $fs->touch($this->getConfigDir() . '/bundles.php');
                $fs->dumpFile($appModePath, $this->mode->value);
            }
        }

        parent::boot();

        if (! Type::hasType(ObjectType::NAME)) {
            // BC for the "object" type removed in DBAL 4 (used by historical migrations and Payum's Token mapping).
            Type::addType(ObjectType::NAME, ObjectType::class);
        }
    }

    #[Override]
    public function getProjectDir(): string
    {
        return \dirname(__DIR__);
    }

    #[Override]
    public function registerBundles(): iterable
    {
        yield from parent::registerBundles();

        if ($this->mode === AppMode::SAAS) {
            yield new SolidWorxPlatformSaasBundle();
            yield new SolidInvoiceSaasBundle();
        } else {
            yield new SolidWorxPlatformLicensingBundle();
        }

        if (null !== ($_SERVER['SOLIDINVOICE_MESSENGER_MONITOR_HOST'] ?? $_ENV['SOLIDINVOICE_MESSENGER_MONITOR_HOST'] ?? null)) {
            yield new ZenstruckMessengerMonitorBundle();
        }
    }

    #[Override]
    protected function prepareContainer(ContainerBuilder $container): void
    {
        parent::prepareContainer($container);

        $container->set(AppMode::class, $this->mode);
        $container->setParameter('app_mode', $this->mode->value);
    }

    /**
     * The default configureContainer() became private in Symfony 8 (it lives in the
     * DependencyInjection component's KernelTrait now), so the default imports are
     * replicated here instead of calling the parent method.
     */
    protected function configureContainer(ContainerConfigurator $container): void
    {
        $configDir = preg_replace('{/config$}', '/{config}', $this->getConfigDir());

        $container->import($configDir . '/{packages}/*.{php,yaml}');
        $container->import($configDir . '/{packages}/' . $this->environment . '/*.{php,yaml}');
        $container->import($configDir . '/{services}.php');
        $container->import($configDir . '/{services}_' . $this->environment . '.php');

        if ('staging' === $this->environment) {
            // Staging should mirror production, so load all prod config
            $container->import($configDir . '/{packages}/prod/*.{php,yaml}');
            $container->import($configDir . '/{services}_prod.php');
        }

        if ($this->mode === AppMode::SAAS) {
            $container->import($configDir . '/{packages}/saas/*.{php,yaml}');
        } else {
            $container->import($configDir . '/{packages}/selfhosted/*.{php,yaml}');
        }
    }

    #[Override]
    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        parent::configureRoutes($routes);

        $configDir = preg_replace('{/config$}', '/{config}', $this->getConfigDir());

        if ($this->mode === AppMode::SAAS) {
            $routes->import($configDir . '/{routes}/saas/*.{php,yaml}');
        } else {
            $routes->import($configDir . '/{routes}/selfhosted/*.{php,yaml}');
        }
    }

    private function getConfigDir(): string
    {
        return $this->getProjectDir() . '/config';
    }

    /**
     * @param list<string> $path
     */
    public static function resolveEnvValues(mixed $value, ContainerBuilder $container = new ContainerBuilder(), array $path = []): mixed
    {
        $container->setParameter('email_verification_enabled', false);

        return self::resolveWithAppDefaults($value, $container, $path);
    }

    /**
     * The `%env(default:...)%` fallbacks platform.yaml names. Every kernel's resolveEnvValues() must end here.
     *
     * @param list<string> $path
     */
    protected static function resolveWithAppDefaults(mixed $value, ContainerBuilder $container, array $path): mixed
    {
        $container->setParameter('notifications_remote_default', true);
        $container->setParameter('notifications_url_default', 'https://notifications.solidworx.co');

        return parent::resolveEnvValues($value, $container, $path);
    }

    #[Override]
    public function __serialize(): array
    {
        return [
            'mode' => $this->mode,
            'environment' => $this->environment,
            'debug' => $this->debug,
        ];
    }

    /**
     * @param array<string, AppMode|string|bool|null> $data
     */
    #[Override]
    public function __unserialize(array $data): void
    {
        // environment/debug keep their "\0*\0" fallbacks: they are protected properties
        // inherited from Symfony's Kernel, so legacy payloads mangle them that way. $mode
        // is private to this class and never existed before it was introduced, so there is
        // no legacy spelling to fall back to - an absent key is simply unusable.
        $environment = $data['environment'] ?? $data["\0*\0environment"];
        $debug = $data['debug'] ?? $data["\0*\0debug"];
        $mode = $data['mode'] ?? null;

        if (\is_object($environment) || \is_object($debug) || ! $mode instanceof AppMode) {
            throw new BadMethodCallException('Cannot unserialize ' . self::class);
        }

        $this->__construct($mode, $environment, $debug);
    }
}
