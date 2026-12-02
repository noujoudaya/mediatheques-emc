<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Exception\BusinessRuleException;
use App\Repository\CopyRepository;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Réservations et file d'attente. Le verrou PESSIMISTIC_WRITE sur la ligne « edition »
 * sert de mutex de la file (docs/MODELE.md § Concurrence) ; ordre des verrous : édition → exemplaire → adhérent.
 */
class ReservationService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Transaction $transaction,
        private readonly ClockInterface $clock,
        private readonly MemberGuard $guard,
        private readonly ReservationRepository $reservations,
        private readonly CopyRepository $copies,
        private readonly LoanRepository $loans,
        #[Autowire(param: 'app.hold_days')] private readonly int $holdDays,
    ) {
    }

    public function reserve(Member $member, Edition $edition, Site $pickupSite): Reservation
    {
        return $this->transaction->run(function () use ($member, $edition, $pickupSite): Reservation {
            $this->em->refresh($edition, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($member, LockMode::PESSIMISTIC_WRITE);
            $now = $this->clock->now();

            $this->guard->assertNotBlocked($member, $now);
            if ($this->copies->countAvailableAt($edition, $pickupSite) > 0) {
                throw new BusinessRuleException(sprintf('Un exemplaire est disponible en rayon à %s : empruntez-le directement.', $pickupSite->getName()));
            }
            if (null !== $this->reservations->findActive($member, $edition)) {
                throw new BusinessRuleException('Cet adhérent a déjà une réservation en cours pour ce document.');
            }
            if ($this->loans->memberHasEditionOnLoan($member, $edition)) {
                throw new BusinessRuleException('Cet adhérent a déjà ce document en prêt.');
            }
            $plan = $member->getPlan();
            if ($this->reservations->countActiveByMember($member) >= $plan->getMaxReservations()) {
                throw new BusinessRuleException(sprintf('Quota de réservations atteint : %d pour la formule %s.', $plan->getMaxReservations(), $plan->getName()));
            }

            $reservation = (new Reservation())->setMember($member)->setEdition($edition)
                ->setPickupSite($pickupSite)->setCreatedAt($now);
            $this->em->persist($reservation);

            return $reservation;
        });
    }

    public function cancel(Reservation $reservation): void
    {
        $this->transaction->run(function () use ($reservation): void {
            $this->em->refresh($reservation->getEdition(), LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($reservation);
            if (!$reservation->isActive()) {
                throw new BusinessRuleException('Cette réservation est déjà clôturée.');
            }
            $heldCopy = ReservationStatus::READY === $reservation->getStatus() ? $reservation->getAssignedCopy() : null;
            $reservation->setStatus(ReservationStatus::CANCELLED);
            if (null !== $heldCopy) {
                $this->em->refresh($heldCopy, LockMode::PESSIMISTIC_WRITE);
                $this->offerToNextInLine($heldCopy);
            }
        });
    }

    /** Commande nocturne : les mises de côté non retirées à temps expirent. @return int nombre de réservations expirées */
    public function expireOverdueHolds(): int
    {
        $count = 0;
        foreach ($this->reservations->findExpiredHolds($this->clock->now()) as $reservation) {
            $expired = $this->transaction->run(function () use ($reservation): bool {
                $this->em->refresh($reservation->getEdition(), LockMode::PESSIMISTIC_WRITE);
                $this->em->refresh($reservation);
                // Re-vérification sous verrou : la réservation a pu être honorée entre-temps.
                if (ReservationStatus::READY !== $reservation->getStatus() || $reservation->getHoldUntil() >= $this->clock->now()) {
                    return false;
                }
                $copy = $reservation->getAssignedCopy();
                $this->em->refresh($copy, LockMode::PESSIMISTIC_WRITE);
                $reservation->setStatus(ReservationStatus::EXPIRED);
                $this->offerToNextInLine($copy);

                return true;
            });
            $count += $expired ? 1 : 0;
        }

        return $count;
    }

    /**
     * Un exemplaire libéré (retour, annulation, expiration) va au premier de la file pour
     * le site où il se trouve : mise de côté de app.hold_days jours. Sinon il redevient disponible.
     * À appeler dans une transaction, édition et exemplaire déjà verrouillés.
     */
    public function offerToNextInLine(Copy $copy): ?Reservation
    {
        $next = $this->reservations->findFirstWaiting($copy->getEdition(), $copy->getSite());
        if (null === $next) {
            $copy->setStatus(CopyStatus::AVAILABLE);

            return null;
        }
        $now = $this->clock->now();
        $next->setStatus(ReservationStatus::READY)->setAssignedCopy($copy)
            ->setReadyAt($now)->setHoldUntil($now->modify("+{$this->holdDays} days"));
        $copy->setStatus(CopyStatus::ON_HOLD);

        return $next;
    }
}
