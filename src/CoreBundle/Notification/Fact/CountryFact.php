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

namespace SolidInvoice\CoreBundle\Notification\Fact;

use Override;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidWorx\Platform\NotificationBundle\Fact\TenantFactProviderInterface;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use function preg_match;
use function strtoupper;

/**
 * The company's ISO 3166-1 alpha-2 country, so the feed can target a notice by country.
 * @see \SolidInvoice\CoreBundle\Tests\Notification\Fact\CountryFactTest
 */
final readonly class CountryFact implements TenantFactProviderInterface
{
    #[Override]
    public function provide(TenantInterface $tenant): array
    {
        $country = $tenant instanceof Company ? $tenant->getCountry() : null;

        if ($country === null || preg_match('/^[A-Za-z]{2}\z/', $country) !== 1) {
            return [];
        }

        return ['country' => strtoupper($country)];
    }
}
