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
    'framework' => [
        'test' => true,
        // Paratest workers share var/cache/test; one pool directory each keeps their rate limiter counts apart.
        'cache' => [
            'directory' => '%kernel.cache_dir%/pools/app%env(default::TEST_TOKEN)%',
        ],
        'session' => [
            'storage_factory_id' => 'session.storage.factory.mock_file',
        ],
        'profiler' => [
            'collect' => false,
        ],
    ],
]);
