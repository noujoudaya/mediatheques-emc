<?php

namespace App\Repository;

use App\Entity\Loan;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Loan>
 */
class LoanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Loan::class);
    }

    public function countOpen(): int
    {
        return (int) $this->createQueryBuilder('l')->select('COUNT(l.id)')
            ->where('l.returnedAt IS NULL')->getQuery()->getSingleScalarResult();
    }

    public function countOverdue(\DateTimeImmutable $now): int
    {
        return (int) $this->createQueryBuilder('l')->select('COUNT(l.id)')
            ->where('l.returnedAt IS NULL')->andWhere('l.dueAt < :now')
            ->setParameter('now', $now)->getQuery()->getSingleScalarResult();
    }
}
