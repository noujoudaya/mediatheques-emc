<?php

namespace App\Repository;

use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\Site;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    public function countByStatus(ReservationStatus $status): int
    {
        return $this->count(['status' => $status]);
    }

    /** Premier de la file (FIFO) pour ce site de retrait, sans exemplaire déjà attribué. */
    public function findFirstWaiting(Edition $edition, Site $pickupSite): ?Reservation
    {
        return $this->createQueryBuilder('r')
            ->where('r.edition = :edition')->andWhere('r.pickupSite = :site')
            ->andWhere('r.status = :waiting')->andWhere('r.assignedCopy IS NULL')
            ->setParameter('edition', $edition)->setParameter('site', $pickupSite)
            ->setParameter('waiting', ReservationStatus::WAITING)
            ->orderBy('r.createdAt', 'ASC')->addOrderBy('r.id', 'ASC')
            ->setMaxResults(1)->getQuery()->getOneOrNullResult();
    }

    public function hasWaiting(Edition $edition): bool
    {
        return $this->count(['edition' => $edition, 'status' => ReservationStatus::WAITING]) > 0;
    }

    public function countActiveByMember(Member $member): int
    {
        return $this->count(['member' => $member, 'status' => [ReservationStatus::WAITING, ReservationStatus::READY]]);
    }

    public function findActive(Member $member, Edition $edition): ?Reservation
    {
        return $this->findOneBy(['member' => $member, 'edition' => $edition, 'status' => [ReservationStatus::WAITING, ReservationStatus::READY]]);
    }

    /** Réservation prête au retrait pour cet exemplaire (mis de côté). */
    public function findReadyForCopy(Copy $copy): ?Reservation
    {
        return $this->findOneBy(['assignedCopy' => $copy, 'status' => ReservationStatus::READY]);
    }

    /** @return list<Reservation> mises de côté dont le délai de retrait est dépassé */
    public function findExpiredHolds(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.status = :ready')->andWhere('r.holdUntil < :now')
            ->setParameter('ready', ReservationStatus::READY)->setParameter('now', $now)
            ->orderBy('r.holdUntil', 'ASC')->getQuery()->getResult();
    }

    /** @return list<Reservation> réservations en attente ou prêtes à retirer */
    public function findActiveByMember(Member $member): array
    {
        return $this->findBy(['member' => $member, 'status' => [ReservationStatus::WAITING, ReservationStatus::READY]], ['createdAt' => 'ASC']);
    }

    /** Rang dans la file d'attente de l'édition pour ce site de retrait (1 = prochain servi). */
    public function queuePosition(Reservation $reservation): int
    {
        return 1 + (int) $this->createQueryBuilder('r')->select('COUNT(r.id)')
            ->where('r.edition = :edition')->andWhere('r.pickupSite = :site')->andWhere('r.status = :waiting')
            ->andWhere('r.createdAt < :createdAt OR (r.createdAt = :createdAt AND r.id < :id)')
            ->setParameter('edition', $reservation->getEdition())->setParameter('site', $reservation->getPickupSite())
            ->setParameter('waiting', ReservationStatus::WAITING)
            ->setParameter('createdAt', $reservation->getCreatedAt())->setParameter('id', $reservation->getId())
            ->getQuery()->getSingleScalarResult();
    }
}
