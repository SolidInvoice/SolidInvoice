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

namespace SolidInvoice\ClientBundle\Listener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Events;
use Doctrine\Persistence\Event\LifecycleEventArgs;
use Doctrine\Persistence\ObjectManager;
use Money\Currency;
use SolidInvoice\ClientBundle\Entity\Client;
use SolidInvoice\ClientBundle\Enum\ClientStatus;
use SolidInvoice\ClientBundle\Notification\ClientCreateNotification;
use SolidInvoice\NotificationBundle\Notification\NotificationManager;
use SolidInvoice\SettingsBundle\SystemConfig;

#[AsDoctrineListener(Events::prePersist)]
#[AsDoctrineListener(Events::postPersist)]
#[AsDoctrineListener(Events::postLoad)]
final readonly class ClientListener
{
    public function __construct(
        private NotificationManager $notification,
        private SystemConfig $config,
    ) {
    }

    /**
     * @param LifecycleEventArgs<ObjectManager> $event
     */
    public function prePersist(LifecycleEventArgs $event): void
    {
        $entity = $event->getObject();

        if (! $entity instanceof Client) {
            return;
        }

        if (! $entity->getId() && ! $entity->getStatus()) {
            $entity->setStatus(ClientStatus::Active);

            if ($entity->getCurrencyCode() === null) {
                $entity->setCurrency($this->config->getCurrency());
            }
        }
    }

    /**
     * @param LifecycleEventArgs<ObjectManager> $event
     */
    public function postLoad(LifecycleEventArgs $event): void
    {
        $entity = $event->getObject();

        if (! $entity instanceof Client) {
            return;
        }

        if (null === $entity->getCurrencyCode()) {
            $entity->setCurrency($this->config->getCurrency());
        } else {
            $entity->setCurrency(new Currency($entity->getCurrencyCode()));
        }
    }

    /**
     * @param LifecycleEventArgs<ObjectManager> $event
     */
    public function postPersist(LifecycleEventArgs $event): void
    {
        $entity = $event->getObject();

        if (! $entity instanceof Client) {
            return;
        }

        // Relies on the selected company, like the rest of client creation (prePersist's currency,
        // the company the platform fills in). Every path that creates clients selects one first: web
        // requests, the API and MCP authenticators, and the dummy-data command. Switching company
        // from inside a flush would change global state under the caller.
        $this->notification->sendNotification(new ClientCreateNotification(['client' => $entity]));
    }
}
