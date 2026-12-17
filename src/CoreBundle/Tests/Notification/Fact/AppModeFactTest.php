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

namespace SolidInvoice\CoreBundle\Tests\Notification\Fact;

use PHPUnit\Framework\TestCase;
use SolidInvoice\AppMode;
use SolidInvoice\CoreBundle\Notification\Fact\AppModeFact;

final class AppModeFactTest extends TestCase
{
    public function testItReportsTheAppMode(): void
    {
        self::assertSame(['app_mode' => 'saas'], new AppModeFact(AppMode::SAAS->value)->provide());
        self::assertSame(['app_mode' => 'self-hosted'], new AppModeFact(AppMode::SELF_HOSTED->value)->provide());
    }
}
