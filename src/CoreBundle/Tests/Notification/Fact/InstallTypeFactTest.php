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
use SolidInvoice\CoreBundle\Notification\Fact\InstallTypeFact;

final class InstallTypeFactTest extends TestCase
{
    public function testItReportsTheInstallTypeOnlyWhenSet(): void
    {
        self::assertSame(['install_type' => 'proxmox-community'], new InstallTypeFact('proxmox-community')->provide());
        self::assertSame([], new InstallTypeFact('')->provide());
    }
}
