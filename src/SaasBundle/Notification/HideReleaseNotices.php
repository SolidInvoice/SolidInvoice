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

namespace SolidInvoice\SaasBundle\Notification;

use Override;
use SolidWorx\Platform\NotificationBundle\Remote\RemoteNotification;
use SolidWorx\Platform\NotificationBundle\Remote\RemoteNotificationFilterInterface;

/**
 * The hosted service is upgraded for its customers, so "Version X is available" is not theirs to act on.
 * SaasBundle is only loaded in SaaS mode, so self-hosted installs keep the release notice.
 */
final readonly class HideReleaseNotices implements RemoteNotificationFilterInterface
{
    #[Override]
    public function accepts(RemoteNotification $notification): bool
    {
        return $notification->kind !== 'release';
    }
}
