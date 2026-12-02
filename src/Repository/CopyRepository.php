<?php

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Site;
use App\Enum\CopyStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Copy>
 */
class CopyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Copy::class);
    }

    /** @return array<string, int> nombre d'exemplaires par statut (valeur de CopyStatus) */
    public function countByStatus(): array
    {
        $rows = $this->createQueryBuilder('c')
            ->select('c.status AS status, COUNT(c.id) AS total')
            ->groupBy('c.status')
            ->getQuery()->getArrayResult();

        return array_column(array_map(fn ($r) => [$r['status']->value, (int) $r['total']], $rows), 1, 0);
    }

    public function countAvailableAt(Edition $edition, Site $site): int
    {
        return $this->count(['edition' => $edition, 'site' => $site, 'status' => CopyStatus::AVAILABLE]);
    }

    /**
     * Disponibilité par édition et par site, en une seule requête pour toute une page du catalogue.
     *
     * @param list<int> $editionIds
     *
     * @return array<int, array<int, array{available: int, total: int}>> [editionId][siteId]
     */
    public function availabilityByEditionAndSite(array $editionIds): array
    {
        if ([] === $editionIds) {
            return [];
        }
        $rows = $this->createQueryBuilder('c')
            ->select('IDENTITY(c.edition) AS edition, IDENTITY(c.site) AS site, COUNT(c.id) AS total')
            ->addSelect('SUM(CASE WHEN c.status = :available THEN 1 ELSE 0 END) AS available')
            ->where('c.edition IN (:ids)')
            ->andWhere('c.status NOT IN (:gone)')
            ->setParameter('ids', $editionIds)
            ->setParameter('available', CopyStatus::AVAILABLE)
            ->setParameter('gone', [CopyStatus::LOST, CopyStatus::DAMAGED])
            ->groupBy('c.edition, c.site')
            ->getQuery()->getArrayResult();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['edition']][(int) $row['site']] = ['available' => (int) $row['available'], 'total' => (int) $row['total']];
        }

        return $result;
    }
}
