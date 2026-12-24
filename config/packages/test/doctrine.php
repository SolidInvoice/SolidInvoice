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

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

return App::config([
    'doctrine' => [
        'dbal' => [
            'connections' => [
                'default' => [
                    'dbname_suffix' => '_test' . env('TEST_TOKEN')->default(''),
                ],
            ],
        ],
        'orm' => [
            'entity_managers' => [
                'default' => [
                    // Doctrine's default cache cannot be warmed with debug off: Gedmo loads entity
                    // metadata while KeyManagementBundle looks for encrypted columns. Prod has a pool too.
                    'metadata_cache_driver' => [
                        'type' => 'pool',
                        'pool' => 'cache.system',
                    ],
                ],
            ],
        ],
    ],
]);
