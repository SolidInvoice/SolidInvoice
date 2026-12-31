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

use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\BigNumber;
use Brick\Math\Exception\MathException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use SolidInvoice\ClientBundle\Entity\Client;
use SolidInvoice\ClientBundle\Entity\Credit;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use function assert;

/**
 * @extends EntityRepository<Credit>
 */
class CreditRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Credit::class);
    }

    /**
     * @throws MathException
     */
    public function addCredit(Client $client, BigNumber | float | int | string $amount): Credit
    {
        return $this->changeCredit($client, static fn (BigInteger | BigDecimal $value): BigNumber => $value->plus($amount));
    }

    /**
     * @throws MathException
     */
    public function deductCredit(Client $client, BigNumber | float | int | string $amount): Credit
    {
        return $this->changeCredit($client, static fn (BigInteger | BigDecimal $value): BigNumber => $value->minus($amount));
    }

    /**
     * @param callable(BigInteger|BigDecimal): BigNumber $change
     *
     * @throws MathException
     */
    private function changeCredit(Client $client, callable $change): Credit
    {
        return $this->getEntityManager()->wrapInTransaction(function (EntityManagerInterface $em) use ($client, $change): Credit {
            $credit = $client->getCredit();

            // Re-read, so a change that another request saved since is not overwritten.
            $em->refresh($credit, LockMode::PESSIMISTIC_WRITE);

            $value = $credit->getValue();
            assert($value instanceof BigInteger || $value instanceof BigDecimal);

            $credit->setValue($change($value));

            $this->save($credit);

            return $credit;
        });
    }
}
