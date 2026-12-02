<?php

namespace App\Repository;

use App\Entity\Edition;
use App\Entity\Site;
use App\Enum\WorkType;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Edition>
 */
class EditionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Edition::class);
    }

    /**
     * Catalogue public : recherche (titre, auteur, ISBN), filtres (type, site où un exemplaire existe), paginé.
     *
     * @return Paginator<Edition>
     */
    public function searchCatalogue(?string $query, ?WorkType $type, ?Site $site, int $page, int $perPage): Paginator
    {
        $qb = $this->createQueryBuilder('e')
            ->addSelect('w')
            ->join('e.work', 'w')
            ->orderBy('w.title', 'ASC')->addOrderBy('e.year', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)->setMaxResults($perPage);

        $query = trim((string) $query);
        if ('' !== $query) {
            // EXISTS plutôt qu'une jointure : pas de doublon quand plusieurs auteurs correspondent.
            $qb->andWhere('w.title LIKE :q OR e.isbn LIKE :isbn OR EXISTS (
                    SELECT 1 FROM App\Entity\WorkContribution wc JOIN wc.contributor c
                    WHERE wc.work = w AND c.fullName LIKE :q)')
                ->setParameter('q', '%'.$query.'%')
                ->setParameter('isbn', '%'.preg_replace('/[^0-9X]/i', '', $query).'%');
            if ('' === preg_replace('/[^0-9X]/i', '', $query)) {
                $qb->setParameter('isbn', '__aucun_isbn__');
            }
        }
        if (null !== $type) {
            $qb->andWhere('w.type = :type')->setParameter('type', $type);
        }
        if (null !== $site) {
            $qb->andWhere('EXISTS (SELECT 1 FROM App\Entity\Copy sc WHERE sc.edition = e AND sc.site = :site)')
                ->setParameter('site', $site);
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    /**
     * Vitrine de l'accueil : les dernières éditions entrées au catalogue (id décroissant),
     * celles qui ont une couverture d'abord.
     *
     * @return list<Edition>
     */
    public function findShowcase(?WorkType $type, int $limit): array
    {
        $qb = $this->createQueryBuilder('e')
            ->addSelect('w')
            ->join('e.work', 'w')
            ->addSelect('CASE WHEN e.coverUrl IS NULL THEN 1 ELSE 0 END AS HIDDEN noCover')
            ->orderBy('noCover', 'ASC')
            ->addOrderBy('e.id', 'DESC')
            ->setMaxResults($limit);

        if (null !== $type) {
            $qb->andWhere('w.type = :type')->setParameter('type', $type);
        }

        return $qb->getQuery()->getResult();
    }
}
