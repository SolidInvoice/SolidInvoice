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

namespace SolidInvoice\InstallBundle\Step;

use Doctrine\Persistence\ManagerRegistry;
use Generator;
use SolidInvoice\CoreBundle\Entity\Version;
use SolidInvoice\CoreBundle\Repository\VersionRepository;
use SolidInvoice\CoreBundle\SolidInvoiceCoreBundle;
use SolidInvoice\InstallBundle\DTO\Installation;
use SolidInvoice\InstallBundle\Installer\Database\Migration;
use SolidWorx\Platform\PlatformBundle\Kms\LocalKeyManager;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * @see \SolidInvoice\InstallBundle\Tests\Step\RunMigrationsStepTest
 */
#[AsTaggedItem('Creating database schema', priority: 10)]
final readonly class RunMigrationsStep implements InstallationStepInterface
{
    public function __construct(
        private Migration $migration,
        private ManagerRegistry $registry,
        private ?LocalKeyManager $keys = null,
    ) {
    }

    public static function priority(): int
    {
        return 10;
    }

    public function execute(Installation $installationData, ?callable $callback = null): Generator
    {
        // A fresh install has no data keys yet, so a missing local master key is simply generated. At boot
        // the database may not have existed yet, so platform:kms:generate-key could not run then.
        $keyPath = $this->keys?->keyPath();

        if (null !== $keyPath && ! file_exists($keyPath)) {
            $this->keys->generate();
        }

        yield from $this->migration->migrate($callback);

        $version = SolidInvoiceCoreBundle::VERSION;

        $entityManager = $this->registry->getManager();

        /** @var VersionRepository $repository */
        $repository = $entityManager->getRepository(Version::class);

        $repository->updateVersion($version);
    }

    public static function getLabel(): string
    {
        return 'Creating database schema';
    }
}
