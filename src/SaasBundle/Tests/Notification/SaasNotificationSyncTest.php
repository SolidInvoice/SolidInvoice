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

namespace SolidInvoice\SaasBundle\Tests\Notification;

use Override;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\CoreBundle\Tests\Functional\SyncsTheNotificationFeed;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\Test\SaasKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The same sync on the hosted service: the release notice is filtered out by HideReleaseNotices.
 */
#[Group('functional')]
final class SaasNotificationSyncTest extends KernelTestCase
{
    use EnsureApplicationInstalled;
    use SyncsTheNotificationFeed;

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    #[Override]
    protected static function appMode(): string
    {
        return 'saas';
    }

    #[Override]
    protected static function releaseNoticeShown(): bool
    {
        return false;
    }
}
