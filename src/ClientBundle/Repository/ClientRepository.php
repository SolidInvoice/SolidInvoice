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

namespace SolidInvoice\ClientBundle\Repository;

use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Exception;
use SolidInvoice\ClientBundle\Entity\Client;
use SolidInvoice\ClientBundle\Enum\ClientStatus;
use SolidInvoice\CoreBundle\Util\ArrayUtil;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use SortDirection;

/**
 * @extends EntityRepository<Client>
 */
class ClientRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Client::class);
    }

    public function getTotalClients(?ClientStatus $status = null): int
    {
        $qb = $this->createQueryBuilder('c');

        $qb->select('COUNT(c.id)');

        if ($status instanceof ClientStatus) {
            $qb->where('c.status = :status')
                ->setParameter('status', $status->value);
        }

        $query = $qb->getQuery();

        try {
            return (int) $query->getSingleScalarResult();
        } catch (NoResultException | NonUniqueResultException) {
            return 0;
        }
    }

    /**
     * @return Client[]
     */
    public function getRecentClients(int $limit = 5): array
    {
        $qb = $this->createQueryBuilder('c');

        $qb->select(
            [
                'c.id',
                'c.name',
                'c.created',
                'c.status',
            ]
        )
            ->orderBy('c.created', SortDirection::Descending)
            ->setMaxResults($limit);

        return $qb->getQuery()->getArrayResult();
    }

    /**
     * @return string[]
     * @throws Exception
     */
    public function getStatusList(): array
    {
        $qb = $this->createQueryBuilder('c');

        $qb->select('DISTINCT c.status');

        return ArrayUtil::column($qb->getQuery()->getResult(), 'status');
    }

    public function getGridQuery(): QueryBuilder
    {
        $qb = $this->createQueryBuilder('c');

        $qb->select('c');

        return $qb;
    }

    public function getArchivedGridQuery(): QueryBuilder
    {
        $this->getEntityManager()->getFilters()->suspend('archivable');

        $qb = $this->createQueryBuilder('c');

        $qb->select('c')
            ->where('c.archived is not null');

        return $qb;
    }

    /**
     * @param list<string> $ids
     */
    public function archiveClients(array $ids): void
    {
        $em = $this->getEntityManager();

        foreach ($ids as $id) {
            $client = $this->find($id);

            if (! $client instanceof Client) {
                continue;
            }

            $client
                ->setArchived(true)
                ->setStatus(ClientStatus::Archived);

            $em->persist($client);
        }

        $em->flush();
    }

    /**
     * @param list<string> $ids
     */
    public function restoreClients(array $ids): void
    {
        $em = $this->getEntityManager();

        $em->getFilters()->disable('archivable');

        foreach ($ids as $id) {
            $client = $this->find($id);

            if (! $client instanceof Client) {
                continue;
            }

            $client
                ->setArchived(null)
                ->setStatus(ClientStatus::Active);

            $em->persist($client);
        }

        $em->flush();

        $em->getFilters()->enable('archivable');
    }

    /**
     * @param list<string> $ids
     */
    public function deleteClients(array $ids): void
    {
        $em = $this->getEntityManager();

        $em->getFilters()->disable('archivable');

        foreach ($ids as $id) {
            $entity = $this->find($id);

            if (! $entity instanceof Client) {
                continue;
            }

            $em->remove($entity);
        }

        $em->flush();

        $em->getFilters()->enable('archivable');
    }

    /**
     * Forces an already-referenced client to load, even when it has since
     * been archived.
     *
     * A document's client is a historical fact about that document, not a
     * browsable client record, so the archivable filter must not block it
     * from loading. Without this, rendering a document whose client was
     * archived throws EntityNotFoundException the moment the lazy client
     * reference is touched.
     */
    public function initializeArchived(?Client $client): void
    {
        $em = $this->getEntityManager();

        if (! $client instanceof Client || ! $em->isUninitializedObject($client)) {
            return;
        }

        $filters = $em->getFilters();
        $filters->suspend('archivable');

        try {
            $em->initializeObject($client);
        } finally {
            $filters->restore('archivable');
        }
    }

    public function findOneByNameIncludingArchived(string $name): ?Client
    {
        $filters = $this->getEntityManager()->getFilters();
        $filters->disable('archivable');

        try {
            return $this->findOneBy(['name' => $name]);
        } finally {
            $filters->enable('archivable');
        }
    }

    public function delete(Client $client): void
    {
        $this->getEntityManager()->remove($client);
        $this->getEntityManager()->flush();
    }
}
