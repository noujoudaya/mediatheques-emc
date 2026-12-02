<?php

namespace App\Repository;

use App\Entity\Penalty;
use App\Entity\Member;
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

    public function sumUnpaidCentsForMember(Member $member): int
    {
        return (int) $this->createQueryBuilder('p')->select('COALESCE(SUM(p.amountCents), 0)')
            ->where('p.member = :member')->andWhere('p.paidAt IS NULL')
            ->setParameter('member', $member)->getQuery()->getSingleScalarResult();
    }

    /** @return list<Penalty> */
    public function findUnpaidByMember(Member $member): array
    {
        return $this->findBy(['member' => $member, 'paidAt' => null], ['createdAt' => 'DESC']);
    }
}
