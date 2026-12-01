<?php

namespace App\Repository;

use App\Entity\Penalty;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Penalty>
 */
class PenaltyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Penalty::class);
    }

    /** Total des pénalités impayées, en centimes. */
    public function sumUnpaidCents(): int
    {
        return (int) $this->createQueryBuilder('p')->select('COALESCE(SUM(p.amountCents), 0)')
            ->where('p.paidAt IS NULL')->getQuery()->getSingleScalarResult();
    }
}
