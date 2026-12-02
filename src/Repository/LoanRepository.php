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

    /** @return list<Loan> prêts en cours, échéance la plus proche d'abord */
    public function findOpenByMember(Member $member): array
    {
        return $this->findBy(['member' => $member, 'returnedAt' => null], ['dueAt' => 'ASC']);
    }

    /** @return list<Loan> derniers prêts rendus */
    public function findReturnedByMember(Member $member, int $limit = 20): array
    {
        return $this->createQueryBuilder('l')
            ->where('l.member = :member')->andWhere('l.returnedAt IS NOT NULL')
            ->setParameter('member', $member)
            ->orderBy('l.returnedAt', 'DESC')->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    /** @return list<Loan> derniers mouvements : prêts et retours, le plus récent d'abord (date du dernier événement) */
    public function findLatestMovements(int $limit = 8): array
    {
        return $this->createQueryBuilder('l')
            ->addSelect('m', 'c', 'e', 'w')
            ->join('l.member', 'm')->join('l.copy', 'c')->join('c.edition', 'e')->join('e.work', 'w')
            ->addSelect('COALESCE(l.returnedAt, l.loanedAt) AS HIDDEN lastEvent')
            ->orderBy('lastEvent', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    /**
     * Nombre de prêts par jour (clé « Y-m-d ») depuis $from. SQL natif : DQL n'a pas de fonction DATE().
     *
     * @return array<string, int>
     */
    public function countPerDaySince(\DateTimeImmutable $from): array
    {
        return $this->countGroupedSince('DATE_FORMAT(loaned_at, \'%Y-%m-%d\')', $from);
    }

    /** @return array<string, int> nombre de prêts par mois (clé « Y-m ») depuis $from */
    public function countPerMonthSince(\DateTimeImmutable $from): array
    {
        return $this->countGroupedSince('DATE_FORMAT(loaned_at, \'%Y-%m\')', $from);
    }

    /** @return array<string, int> */
    private function countGroupedSince(string $bucketSql, \DateTimeImmutable $from): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllKeyValue(
            "SELECT $bucketSql AS bucket, COUNT(*) FROM loan WHERE loaned_at >= :from GROUP BY bucket",
            ['from' => $from->format('Y-m-d H:i:s')],
        );

        return array_map('intval', $rows);
    }

    /** @return list<array{editionId: int, loanCount: int}> les éditions les plus empruntées (tout l'historique) */
    public function findMostBorrowedEditionIds(int $limit): array
    {
        return array_map(static fn (array $row): array => ['editionId' => (int) $row['editionId'], 'loanCount' => (int) $row['loanCount']],
            $this->createQueryBuilder('l')
                ->select('IDENTITY(c.edition) AS editionId', 'COUNT(l.id) AS loanCount')
                ->join('l.copy', 'c')
                ->groupBy('editionId')
                ->orderBy('loanCount', 'DESC')
                ->addOrderBy('editionId', 'ASC')
                ->setMaxResults($limit)
                ->getQuery()->getArrayResult());
    }
}
