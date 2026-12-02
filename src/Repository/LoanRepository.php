<?php

namespace App\Repository;

use App\Entity\Loan;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Member;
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

    public function findOpenByCopy(Copy $copy): ?Loan
    {
        return $this->findOneBy(['copy' => $copy, 'returnedAt' => null]);
    }

    public function countOpenByMember(Member $member): int
    {
        return $this->count(['member' => $member, 'returnedAt' => null]);
    }

    public function memberHasEditionOnLoan(Member $member, Edition $edition): bool
    {
        return (bool) $this->createQueryBuilder('l')->select('COUNT(l.id)')
            ->join('l.copy', 'c')
            ->where('l.member = :member')->andWhere('c.edition = :edition')->andWhere('l.returnedAt IS NULL')
            ->setParameter('member', $member)->setParameter('edition', $edition)
            ->getQuery()->getSingleScalarResult();
    }
}
