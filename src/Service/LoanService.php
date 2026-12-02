<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Penalty;
use App\Enum\CopyStatus;
use App\Enum\PenaltyType;
use App\Enum\ReservationStatus;
use App\Exception\BusinessRuleException;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Prêt, retour, prolongation. Chaque opération : une transaction, verrous PESSIMISTIC_WRITE
 * dans l'ordre édition → exemplaire → adhérent (docs/MODELE.md § Concurrence).
 */
class LoanService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Transaction $transaction,
        private readonly ClockInterface $clock,
        private readonly MemberGuard $guard,
        private readonly LoanRepository $loans,
        private readonly ReservationRepository $reservations,
        private readonly ReservationService $reservationService,
    ) {
    }

    public function borrow(Member $member, Copy $copy): Loan
    {
        try {
            return $this->transaction->run(function () use ($member, $copy): Loan {
                $this->em->refresh($copy->getEdition(), LockMode::PESSIMISTIC_WRITE);
                $this->em->refresh($copy, LockMode::PESSIMISTIC_WRITE); // statut relu sous verrou
                $this->em->refresh($member, LockMode::PESSIMISTIC_WRITE); // quota compté sous verrou
                $now = $this->clock->now();

                $this->guard->assertNotBlocked($member, $now);
                $plan = $member->getPlan();
                if ($this->loans->countOpenByMember($member) >= $plan->getMaxLoans()) {
                    throw new BusinessRuleException(sprintf('Quota atteint : %d prêts simultanés pour la formule %s.', $plan->getMaxLoans(), $plan->getName()));
                }

                if (CopyStatus::ON_HOLD === $copy->getStatus()) {
                    // Mis de côté : seul le réservant peut l'emprunter ; sa réservation est alors honorée.
                    $hold = $this->reservations->findReadyForCopy($copy);
                    if (null === $hold || $hold->getMember() !== $member) {
                        throw new BusinessRuleException('Cet exemplaire est mis de côté pour un autre adhérent.');
                    }
                    $hold->setStatus(ReservationStatus::FULFILLED);
                } elseif (CopyStatus::AVAILABLE !== $copy->getStatus()) {
                    throw new BusinessRuleException(sprintf("Cet exemplaire n'est pas disponible (statut : %s).", $copy->getStatus()->label()));
                }

                $loan = (new Loan())->setMember($member)->setCopy($copy)->setLoanedAt($now)
                    ->setDueAt($now->modify('+'.$plan->getLoanDays().' days'));
                $copy->setStatus(CopyStatus::ON_LOAN);
                $this->em->persist($loan);

                return $loan;
            });
        } catch (UniqueConstraintViolationException) {
            // Filet de sécurité : index unique loan.active_copy_id (un seul prêt ouvert par exemplaire).
            throw new BusinessRuleException('Cet exemplaire est déjà en prêt.');
        }
    }

    /** Retour (toujours accepté) : pénalité de retard éventuelle, puis exemplaire au premier de la file. */
    public function return(Copy $copy): Loan
    {
        return $this->transaction->run(function () use ($copy): Loan {
            $this->em->refresh($copy->getEdition(), LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($copy, LockMode::PESSIMISTIC_WRITE);
            $loan = $this->loans->findOpenByCopy($copy)
                ?? throw new BusinessRuleException('Aucun prêt en cours pour cet exemplaire.');
            $now = $this->clock->now();
            $loan->setReturnedAt($now);

            $fee = $this->lateFeeCents($loan, $now);
            if ($fee > 0) {
                $this->em->persist((new Penalty())->setMember($loan->getMember())->setLoan($loan)
                    ->setType(PenaltyType::LATE)->setAmountCents($fee)->setCreatedAt($now));
            }
            $this->reservationService->offerToNextInLine($copy);

            return $loan;
        });
    }

    public function renew(Loan $loan): Loan
    {
        return $this->transaction->run(function () use ($loan): Loan {
            $this->em->refresh($loan->getCopy()->getEdition(), LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($loan, LockMode::PESSIMISTIC_WRITE);
            $now = $this->clock->now();
            $member = $loan->getMember();
            $plan = $member->getPlan();

            if ($loan->isReturned()) {
                throw new BusinessRuleException('Ce prêt est déjà clôturé.');
            }
            if ($loan->isOverdue($now)) {
                throw new BusinessRuleException('Ce prêt est en retard : la prolongation est impossible.');
            }
            if ($loan->getRenewalCount() >= $plan->getMaxRenewals()) {
                throw new BusinessRuleException(sprintf('Nombre maximal de prolongations atteint (%d pour la formule %s).', $plan->getMaxRenewals(), $plan->getName()));
            }
            if ($this->reservations->hasWaiting($loan->getCopy()->getEdition())) {
                throw new BusinessRuleException("Un autre adhérent attend ce document : la prolongation est refusée.");
            }
            $this->guard->assertNotBlocked($member, $now);

            $loan->setDueAt($loan->getDueAt()->modify('+'.$plan->getLoanDays().' days'))
                ->setRenewalCount($loan->getRenewalCount() + 1);

            return $loan;
        });
    }

    /** Montant journalier de la formule × jours de retard (jour entamé = dû), plafonné au prix de remplacement. */
    public function lateFeeCents(Loan $loan, \DateTimeImmutable $returnedAt): int
    {
        $lateSeconds = $returnedAt->getTimestamp() - $loan->getDueAt()->getTimestamp();
        if ($lateSeconds <= 0) {
            return 0;
        }
        $days = (int) ceil($lateSeconds / 86400);

        return min($days * $loan->getMember()->getPlan()->getDailyFineCents(), $loan->getCopy()->getReplacementPriceCents());
    }
}
