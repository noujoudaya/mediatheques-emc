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
}
