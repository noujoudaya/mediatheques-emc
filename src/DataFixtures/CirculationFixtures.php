<?php

namespace App\DataFixtures;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Penalty;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Transfer;
use App\Enum\CopyStatus;
use App\Enum\MemberStatus;
use App\Enum\PenaltyType;
use App\Enum\ReservationStatus;
use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Symfony\Component\Clock\ClockInterface;

/**
 * Prêts, réservations, transferts et pénalités, cohérents avec le statut des exemplaires.
 *
 * Principe : rien n'est tiré au hasard « à plat ». Chaque exemplaire reçoit une chronologie :
 *   1. un HISTORIQUE (prêts rendus, retards → pénalités, mises de côté honorées ou expirées,
 *      transferts reçus) qui s'arrête à une date butoir propre à l'exemplaire ;
 *   2. un PRÉSENT (prêt en cours, mise de côté, transit, perte, dégradation) qui découle
 *      de son dernier événement. Sans événement présent, l'exemplaire est disponible.
 * Les prêts et réservations en cours respectent les règles de DECISIONS.md à leur date :
 * adhérent actif, abonnement valide, impayés < 20 MAD, quotas de la formule.
 */
class CirculationFixtures extends Fixture implements DependentFixtureInterface
{
    private const HOLD_DAYS = 5;                 // délai de retrait (DECISIONS, question 3)
    private const BLOCKING_DEBT_CENTS = 2_000;   // impayés bloquants : 20 MAD
    private const HISTORY_MONTHS = 18;           // profondeur de l'historique simulé
    /** Nombre moyen de prêts passés par exemplaire, selon la popularité de l'œuvre (0 à 5). */
    private const PAST_LOANS = [0, 1.0, 2.0, 3.5, 5.0, 7.0];
    /** Probabilité (%) qu'un exemplaire soit en prêt aujourd'hui, selon la popularité. */
    private const ON_LOAN_PERCENT = [0, 10, 20, 30, 40, 55];

    private Randomizer $random;
    private ObjectManager $manager;
    private \DateTimeImmutable $now;
    private Member $demo;
    /** @var array<int, Site> sites indexés par id */
    private array $sites = [];
    /** @var array<int, list<Member>> adhérents par site de rattachement */
    private array $membersBySite = [];
    /** @var list<Member> */
    private array $members = [];
    /** @var array<string, int> popularité par titre d'œuvre */
    private array $popularity = [];

    // État courant, pour vérifier les règles au fil de la simulation.
    /** @var array<int, int> */
    private array $openLoans = [];
    /** @var array<int, int> */
    private array $activeReservations = [];
    /** @var array<int, array<int, true>> éditions empruntées ou réservées par adhérent */
    private array $busyEditions = [];
    /** @var array<int, list<Penalty>> */
    private array $penalties = [];

    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public function getDependencies(): array
    {
        return [AccountFixtures::class, CatalogueFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $this->manager = $manager;
        $this->random = new Randomizer(new Xoshiro256StarStar(2027));
        $this->now = $this->clock->now();
        $this->demo = $this->getReference(AccountFixtures::DEMO_MEMBER, Member::class);
        foreach ($manager->getRepository(Site::class)->findAll() as $site) {
            $this->sites[$site->getId()] = $site;
        }
        $this->members = $manager->getRepository(Member::class)->findAll();
        foreach ($this->members as $member) {
            $this->membersBySite[$member->getHomeSite()->getId()][] = $member;
        }
        foreach (CatalogueFixtures::dataset() as $work) {
            $this->popularity[$work['title']] = $work['popularity'];
        }

        /** @var array<int, list<Copy>> $byEdition */
        $byEdition = [];
        foreach ($manager->getRepository(Copy::class)->findBy([], ['id' => 'ASC']) as $copy) {
            $byEdition[$copy->getEdition()->getId()][] = $copy;
        }

        // ---------------------------------------------------------------------
        // 1. Plan : pour chaque exemplaire, la fin de son historique et son « présent ».
        //    Les scénarios de démonstration sont choisis d'abord, le reste ensuite.
        // ---------------------------------------------------------------------
        $plan = [];      // copyId => ['copy' => Copy, 'until' => fin de l'historique]
        $steps = [];     // list of ['order' => int, 'run' => callable] : le « présent », exécuté par ordre croissant
        $special = [];   // copyId => true : exemplaires réservés à un scénario
        $add = function (Copy $copy, \DateTimeImmutable $until, int $order, callable $present) use (&$plan, &$steps, &$special): void {
            $plan[$copy->getId()] = ['copy' => $copy, 'until' => $until];
            $steps[] = ['order' => $order, 'run' => $present];
            $special[$copy->getId()] = true;
        };
        $daysAgo = fn (int $days) => $this->at($this->now->modify("-$days days"));

        // a) Deux files d'attente : tous les exemplaires de l'édition sont prêtés AVANT
        //    la première réservation, sinon la réservation aurait reçu un exemplaire.
        $queues = [
            ["Harry Potter à l'école des sorciers", [13, 16, 20, 35], [12, 8, 5, 2], 1],
            ["L'Arabe du futur", [9, 11, 30], [6, 3], null],
        ];
        foreach ($queues as [$title, $loanAges, $reservationAges, $demoPosition]) {
            $copies = $this->frenchEditionWithMostCopies($byEdition, $title);
            foreach ($copies as $i => $copy) {
                $loanedAt = $daysAgo($loanAges[$i % count($loanAges)] + intdiv($i, count($loanAges)));
                $add($copy, $loanedAt->modify('-1 day'), 10, fn () => $this->currentLoan($copy, $loanedAt, forced: true));
            }
            // Les réservations sont créées une fois tous les prêts posés (order 20 > 10).
            $steps[] = ['order' => 20, 'run' => function () use ($copies, $reservationAges, $demoPosition, $daysAgo) {
                $edition = $copies[0]->getEdition();
                foreach ($reservationAges as $position => $age) {
                    $createdAt = $daysAgo($age);
                    $member = $position === $demoPosition ? $this->demo : $this->eligibleMember($edition, forReservation: true, at: $createdAt);
                    $this->reservation($member, $edition, $member->getHomeSite(), ReservationStatus::WAITING, $createdAt);
                }
            }];
        }

        // b) Éditions à deux exemplaires pour les mises de côté et les transferts :
        //    l'autre exemplaire est prêté avant la réservation, ce qui la justifie.
        $pairs = $this->frenchEditionsWithTwoCopies($byEdition, $special);
        $scenarios = ['ready-demo', 'ready-transfer', 'ready-transfer', 'transit-reservation', 'transit-reservation'];
        foreach ($scenarios as $i => $scenario) {
            [$copy, $other] = $pairs[$i];
            if ('ready-demo' === $scenario && $copy->getSite() !== $this->demo->getHomeSite()) {
                [$copy, $other] = [$other, $copy];
                $copy->setSite($this->demo->getHomeSite()); // mise de côté au site de l'adhérente
            }
            $createdAt = $daysAgo(match ($scenario) { 'ready-demo' => 10, 'ready-transfer' => 4, default => 1 });
            $otherLoanedAt = $createdAt->modify('-'.$this->int(2, 6).' days');
            $add($other, $otherLoanedAt->modify('-1 day'), 10, fn () => $this->currentLoan($other, $otherLoanedAt, forced: true));
            $until = 'ready-demo' === $scenario ? $createdAt->modify('-25 days') : $createdAt->modify('-1 day');
            $add($copy, $until, 30, fn () => match ($scenario) {
                'ready-demo' => $this->readyAfterReturn($copy, $this->demo, $createdAt),
                'ready-transfer' => $this->readyAfterTransfer($copy, $createdAt),
                'transit-reservation' => $this->inTransitForReservation($copy, $createdAt),
            });
        }

        // c) Pertes, dégradations, transferts de rééquilibrage en cours, prêts de l'adhérente de démo.
        $pool = $this->popularCopies($byEdition, $special);
        foreach (['lost', 'lost', 'lost', 'lost', 'damaged-out', 'damaged-out', 'damaged-out', 'damaged-kept', 'damaged-kept', 'rebalance', 'rebalance', 'demo-loan', 'demo-overdue'] as $i => $scenario) {
            $copy = $pool[$i];
            [$until, $present] = match ($scenario) {
                'lost' => [$at = $daysAgo($this->int(90, 200)), fn () => $this->lostLoan($copy, $at)],
                'damaged-out' => [$at = $daysAgo($this->int(20, 80)), fn () => $this->damagedLoan($copy, $at, keepInCirculation: false)],
                'damaged-kept' => [$at = $daysAgo($this->int(20, 80)), fn () => $this->damagedLoan($copy, $at, keepInCirculation: true)],
                'rebalance' => [$at = $daysAgo($this->int(1, 2)), fn () => $this->rebalanceInTransit($copy, $at)],
                'demo-loan' => [$at = $daysAgo(10), fn () => $this->currentLoan($copy, $at, member: $this->demo)],
                'demo-overdue' => [$at = $daysAgo(26), fn () => $this->currentLoan($copy, $at, member: $this->demo)], // 21 j → 5 j de retard
            };
            // Pertes et dégradations sont des événements PASSÉS : elles passent en premier (order 5),
            // pour que leurs pénalités comptent dans le blocage des prêts en cours créés ensuite.
            $isPast = \in_array($scenario, ['lost', 'damaged-out', 'damaged-kept'], true);
            $add($copy, $until->modify('-1 day'), $isPast ? 5 : 10, $present);
        }

        // d) Tous les autres exemplaires : prêt en cours éventuel, selon la popularité.
        foreach ($byEdition as $copies) {
            foreach ($copies as $copy) {
                if (isset($special[$copy->getId()])) {
                    continue;
                }
                $percent = self::ON_LOAN_PERCENT[$this->popularityOf($copy)] * ($this->isMainLanguage($copy) ? 1 : 0.4);
                if ($this->int(1, 100) > $percent) {
                    $plan[$copy->getId()] = ['copy' => $copy, 'until' => $this->now->modify('-1 day')]; // restera disponible
                    continue;
                }
                $roll = $this->int(1, 100);
                [$age, $renewed] = match (true) {
                    $roll <= 70 => [$this->int(1, 20), false],   // dans les délais (la durée minimale est 21 j)
                    $roll <= 82 => [$this->int(22, 40), true],   // prolongé une fois : pas en retard
                    default => [$this->int(29, 75), false],      // en retard, quelle que soit la formule
                };
                $loanedAt = $daysAgo($age);
                $plan[$copy->getId()] = ['copy' => $copy, 'until' => $loanedAt->modify('-1 day')];
                $steps[] = ['order' => 40, 'run' => fn () => $this->currentLoan($copy, $loanedAt, renewed: $renewed)];
            }
        }

        // ---------------------------------------------------------------------
        // 2. Historique de tous les exemplaires (les pénalités passées comptent pour les blocages).
        // ---------------------------------------------------------------------
        foreach ($plan as $copyId => $entry) {
            $this->history($entry['copy'], $entry['until'], allowSiteChanges: !isset($special[$copyId]));
        }

        // 3. Le présent, dans l'ordre : pertes et dégradations (5), prêts imposés (10), files d'attente (20), scénarios (30), le reste (40).
        usort($steps, fn ($a, $b) => $a['order'] <=> $b['order']); // tri stable depuis PHP 8
        foreach ($steps as $step) {
            ($step['run'])();
        }

        // 4. Quelques réservations annulées par leurs auteurs.
        $editions = array_keys($byEdition);
        for ($i = 0; $i < 12; ++$i) {
            $member = $this->pick($this->members);
            $edition = $byEdition[$this->pick($editions)][0]->getEdition();
            $this->reservation($member, $edition, $member->getHomeSite(), ReservationStatus::CANCELLED, $this->at($this->now->modify('-'.$this->int(5, 300).' days')));
        }

        $manager->flush();
    }

    // =========================================================================
    // Historique
    // =========================================================================

    /**
     * Prêts passés d'un exemplaire, sans chevauchement, entre son acquisition (ou il y a 18 mois)
     * et la date butoir. Après chaque retour, un événement peut suivre : réservation honorée,
     * mise de côté expirée, transfert de rééquilibrage, retour dans l'autre site.
     */
    private function history(Copy $copy, \DateTimeImmutable $until, bool $allowSiteChanges): void
    {
        $from = max($copy->getAcquiredAt(), $this->now->modify('-'.self::HISTORY_MONTHS.' months'));
        $mean = self::PAST_LOANS[$this->popularityOf($copy)] * ($this->isMainLanguage($copy) ? 1 : 0.3);
        $count = $this->int((int) floor($mean * 0.5), (int) ceil($mean * 1.5));
        $cursor = $from;
        $pending = null; // réservation à honorer par le prêt suivant : [adhérent, créée le, prête le]

        for ($i = 0; $i < $count; ++$i) {
            $member = $pending[0] ?? $this->pickMember($copy->getSite());
            // Prêt au réservant dans le délai de retrait, sinon quelques jours après le dernier événement.
            $loanedAt = $pending ? $cursor->modify('+'.$this->int(0, self::HOLD_DAYS - 1).' days') : $this->at($cursor->modify('+'.$this->int(1, 25).' days'));
            $after = $this->int(1, 100); // événement qui suivra ce prêt, tiré d'avance :
            // une réservation arrivera pendant ce prêt (≤ 11) → pas de prolongation (DECISIONS, « Prolongation »).
            $renewals = $after > 11 && $this->int(1, 100) <= 20 ? 1 : 0;
            $dueAt = $loanedAt->modify('+'.($member->getPlan()->getLoanDays() * (1 + $renewals)).' days');
            $lateDays = $this->int(1, 100) <= 15 ? $this->int(1, 20) : 0;
            $returnedAt = $lateDays > 0
                ? $dueAt->modify("+$lateDays days")
                : $this->at($loanedAt->modify('+'.$this->int(2, $member->getPlan()->getLoanDays() * (1 + $renewals) - 1).' days'));
            if ($returnedAt >= $until) {
                break; // la réservation en attente de ce prêt n'est alors jamais créée
            }

            $loan = (new Loan())->setMember($member)->setCopy($copy)->setLoanedAt($loanedAt)
                ->setDueAt($dueAt)->setRenewalCount($renewals)->setReturnedAt($returnedAt);
            $this->manager->persist($loan);
            if (null !== $pending) {
                // Le prêt a bien eu lieu : la réservation qu'il honore est créée, déjà clôturée.
                [$reserver, $createdAt, $readyAt] = $pending;
                $this->reservation($reserver, $copy->getEdition(), $copy->getSite(), ReservationStatus::FULFILLED,
                    $createdAt, $readyAt, $readyAt->modify('+'.self::HOLD_DAYS.' days'), $copy);
                $pending = null;
            }
            if ($lateDays > 0) {
                $amount = min($lateDays * $member->getPlan()->getDailyFineCents(), $copy->getReplacementPriceCents());
                $this->penalty($member, $loan, PenaltyType::LATE, $amount, $returnedAt);
            }
            $cursor = $returnedAt;

            if ($after <= 8 && $i < $count - 1) {
                // Réservation faite pendant le prêt, honorée au retour : mise de côté puis prêt au réservant.
                $pending = [$this->pickMember($copy->getSite(), exclude: $member), $this->at($loanedAt->modify('+1 day')), $returnedAt];
            } elseif ($after <= 11 && $returnedAt->modify('+'.self::HOLD_DAYS.' days') < $until) {
                // Mise de côté jamais retirée : la réservation expire.
                $this->reservation($this->pickMember($copy->getSite()), $copy->getEdition(), $copy->getSite(), ReservationStatus::EXPIRED,
                    $this->at($loanedAt->modify('+1 day')), $returnedAt, $returnedAt->modify('+'.self::HOLD_DAYS.' days'), $copy);
                $cursor = $returnedAt->modify('+'.self::HOLD_DAYS.' days');
            } elseif ($allowSiteChanges && $after <= 14 && $returnedAt->modify('+6 days') < $until) {
                // Rééquilibrage : envoyé vers l'autre site, reçu un ou deux jours plus tard.
                $sentAt = $this->at($returnedAt->modify('+'.$this->int(1, 3).' days'));
                $receivedAt = $this->at($sentAt->modify('+'.$this->int(1, 2).' days'));
                $this->transfer($copy, null, TransferReason::REBALANCE, $sentAt, $receivedAt);
                $cursor = $receivedAt;
            } elseif ($allowSiteChanges && $after <= 24) {
                $copy->setSite($this->otherSite($copy->getSite())); // collection flottante : rendu dans l'autre site
            }
        }
    }

    // =========================================================================
    // Le présent de chaque exemplaire
    // =========================================================================

    private function currentLoan(Copy $copy, \DateTimeImmutable $loanedAt, bool $forced = false, ?Member $member = null, bool $renewed = false): void
    {
        $member ??= $this->eligibleMember($copy->getEdition(), forReservation: false, at: $loanedAt, preferredSite: $copy->getSite());
        if (null === $member) {
            if ($forced) {
                throw new \LogicException('Aucun adhérent éligible pour un prêt imposé par un scénario.');
            }

            return; // personne d'éligible : l'exemplaire reste disponible
        }
        $days = $member->getPlan()->getLoanDays() * ($renewed ? 2 : 1);
        $loan = (new Loan())->setMember($member)->setCopy($copy)->setLoanedAt($loanedAt)
            ->setDueAt($loanedAt->modify("+$days days"))->setRenewalCount($renewed ? 1 : 0);
        $this->manager->persist($loan);
        $copy->setStatus(CopyStatus::ON_LOAN);
        $this->openLoans[$member->getId()] = ($this->openLoans[$member->getId()] ?? 0) + 1;
        $this->busyEditions[$member->getId()][$copy->getEdition()->getId()] = true;
    }

    /** Réservation honorée par le retour d'un autre adhérent, au site de retrait : mise de côté. */
    private function readyAfterReturn(Copy $copy, Member $member, \DateTimeImmutable $createdAt): void
    {
        $readyAt = $this->at($this->now->modify('-2 days'));
        $borrower = $this->pickMember($copy->getSite(), exclude: $member);
        $loanedAt = $createdAt->modify('-12 days'); // l'exemplaire était déjà prêté quand la réservation a été faite
        $this->manager->persist((new Loan())->setMember($borrower)->setCopy($copy)->setLoanedAt($loanedAt)
            ->setDueAt($loanedAt->modify('+'.$borrower->getPlan()->getLoanDays().' days'))->setReturnedAt($readyAt));
        $this->reservation($member, $copy->getEdition(), $copy->getSite(), ReservationStatus::READY,
            $createdAt, $readyAt, $readyAt->modify('+'.self::HOLD_DAYS.' days'), $copy);
        $copy->setStatus(CopyStatus::ON_HOLD);
    }

    /** Exemplaire disponible dans l'autre site : transfert immédiat, reçu, mis de côté. */
    private function readyAfterTransfer(Copy $copy, \DateTimeImmutable $createdAt): void
    {
        $pickup = $this->otherSite($copy->getSite());
        $member = $this->eligibleMember($copy->getEdition(), forReservation: true, preferredSite: $pickup, strictSite: true);
        $readyAt = $this->at($createdAt->modify('+'.$this->int(1, 2).' days'));
        $reservation = $this->reservation($member, $copy->getEdition(), $pickup, ReservationStatus::READY,
            $createdAt, $readyAt, $readyAt->modify('+'.self::HOLD_DAYS.' days'), $copy);
        $this->transfer($copy, $reservation, TransferReason::RESERVATION, $createdAt, $readyAt);
        $copy->setStatus(CopyStatus::ON_HOLD);
    }

    /** Transfert parti hier vers le site de retrait : la réservation attend son arrivée. */
    private function inTransitForReservation(Copy $copy, \DateTimeImmutable $createdAt): void
    {
        $pickup = $this->otherSite($copy->getSite());
        $member = $this->eligibleMember($copy->getEdition(), forReservation: true, preferredSite: $pickup, strictSite: true);
        $reservation = $this->reservation($member, $copy->getEdition(), $pickup, ReservationStatus::WAITING, $createdAt, assignedCopy: $copy);
        $this->transfer($copy, $reservation, TransferReason::RESERVATION, $createdAt, null);
        $copy->setStatus(CopyStatus::IN_TRANSIT);
    }

    private function rebalanceInTransit(Copy $copy, \DateTimeImmutable $sentAt): void
    {
        $this->transfer($copy, null, TransferReason::REBALANCE, $sentAt, null);
        $copy->setStatus(CopyStatus::IN_TRANSIT);
    }

    /** Prêt déclaré perdu : prêt clôturé, pénalité = prix de remplacement (DECISIONS, « Perte »). */
    private function lostLoan(Copy $copy, \DateTimeImmutable $loanedAt): void
    {
        $member = $this->pickMember($copy->getSite());
        $dueAt = $loanedAt->modify('+'.$member->getPlan()->getLoanDays().' days');
        $declaredAt = $this->at($dueAt->modify('+'.$this->int(15, 40).' days'));
        $loan = (new Loan())->setMember($member)->setCopy($copy)->setLoanedAt($loanedAt)->setDueAt($dueAt)->setReturnedAt($declaredAt);
        $this->manager->persist($loan);
        $this->penalty($member, $loan, PenaltyType::LOST, $copy->getReplacementPriceCents(), $declaredAt);
        $copy->setStatus(CopyStatus::LOST);
    }

    /** Rendu abîmé : montant ≤ prix de remplacement ; l'exemplaire reste ou non en circulation. */
    private function damagedLoan(Copy $copy, \DateTimeImmutable $loanedAt, bool $keepInCirculation): void
    {
        $member = $this->pickMember($copy->getSite());
        $days = $member->getPlan()->getLoanDays();
        $returnedAt = $this->at($loanedAt->modify('+'.$this->int(5, $days - 1).' days'));
        $loan = (new Loan())->setMember($member)->setCopy($copy)->setLoanedAt($loanedAt)
            ->setDueAt($loanedAt->modify("+$days days"))->setReturnedAt($returnedAt);
        $this->manager->persist($loan);
        $share = $keepInCirculation ? $this->int(20, 30) : $this->int(40, 100); // % du prix
        $amount = max(500, intdiv($copy->getReplacementPriceCents() * $share, 100 * 500) * 500);
        $this->penalty($member, $loan, PenaltyType::DAMAGED, min($amount, $copy->getReplacementPriceCents()), $returnedAt);
        $copy->setStatus($keepInCirculation ? CopyStatus::AVAILABLE : CopyStatus::DAMAGED);
    }

    // =========================================================================
    // Création des entités
    // =========================================================================

    private function reservation(Member $member, Edition $edition, Site $pickup, ReservationStatus $status, \DateTimeImmutable $createdAt,
        ?\DateTimeImmutable $readyAt = null, ?\DateTimeImmutable $holdUntil = null, ?Copy $assignedCopy = null): Reservation
    {
        $reservation = (new Reservation())->setMember($member)->setEdition($edition)->setPickupSite($pickup)
            ->setCreatedAt($createdAt)->setReadyAt($readyAt)->setHoldUntil($holdUntil)->setAssignedCopy($assignedCopy)
            ->setStatus($status);
        $this->manager->persist($reservation);
        if ($status->isActive()) {
            $this->activeReservations[$member->getId()] = ($this->activeReservations[$member->getId()] ?? 0) + 1;
            $this->busyEditions[$member->getId()][$edition->getId()] = true;
        }

        return $reservation;
    }

    /** Transfert vers l'autre site ; reçu → l'exemplaire y est rattaché. En transit → il reste rattaché à son site de départ. */
    private function transfer(Copy $copy, ?Reservation $reservation, TransferReason $reason, \DateTimeImmutable $sentAt, ?\DateTimeImmutable $receivedAt): void
    {
        $from = $copy->getSite();
        $to = $this->otherSite($from);
        $this->manager->persist((new Transfer())->setCopy($copy)->setReservation($reservation)->setReason($reason)
            ->setFromSite($from)->setToSite($to)->setSentAt($sentAt)->setReceivedAt($receivedAt)
            ->setStatus(null === $receivedAt ? TransferStatus::IN_TRANSIT : TransferStatus::RECEIVED));
        if (null !== $receivedAt) {
            $copy->setSite($to);
        }
    }

    /** Pénalité payée dans 75 % des cas (sous 15 jours). L'adhérente de démo garde une petite dette non bloquante. */
    private function penalty(Member $member, Loan $loan, PenaltyType $type, int $amountCents, \DateTimeImmutable $createdAt): void
    {
        $paidAt = $this->int(1, 100) <= 75 ? $this->at($createdAt->modify('+'.$this->int(0, 15).' days')) : null;
        if ($member === $this->demo) {
            $alreadyOwes = [] !== array_filter($this->penalties[$member->getId()] ?? [], fn (Penalty $p) => !$p->isPaid());
            $paidAt = !$alreadyOwes && $amountCents <= 1_000 ? null : $this->at($createdAt->modify('+2 days'));
        }
        if (null !== $paidAt && $paidAt > $this->now) {
            $paidAt = null;
        }
        $penalty = (new Penalty())->setMember($member)->setLoan($loan)->setType($type)
            ->setAmountCents($amountCents)->setCreatedAt($createdAt)->setPaidAt($paidAt);
        $this->manager->persist($penalty);
        $this->penalties[$member->getId()][] = $penalty;
    }

    // =========================================================================
    // Choix des adhérents
    // =========================================================================

    /** Emprunteur d'un prêt passé : sans contrôle de règles (le passé est le passé), surtout du même site. */
    private function pickMember(Site $site, ?Member $exclude = null): Member
    {
        do {
            $member = $this->int(1, 1000) <= 4 ? $this->demo
                : $this->pick($this->int(1, 100) <= 70 ? $this->membersBySite[$site->getId()] : $this->members);
        } while ($member === $exclude);

        return $member;
    }

    /**
     * Adhérent qui a le droit d'emprunter (ou de réserver) cette édition à cette date :
     * actif, abonnement valide, impayés < 20 MAD, quota non atteint, édition pas déjà empruntée
     * ou réservée par lui. L'adhérente de démo n'est jamais tirée au sort (ses scénarios sont fixés).
     */
    private function eligibleMember(Edition $edition, bool $forReservation, ?\DateTimeImmutable $at = null, ?Site $preferredSite = null, bool $strictSite = false): ?Member
    {
        $at ??= $this->now;
        // On essaie d'abord les adhérents du site (70 % du temps, ou toujours si $strictSite), puis tout le monde.
        $sameSite = null !== $preferredSite && ($strictSite || $this->int(1, 100) <= 70)
            ? $this->random->shuffleArray($this->membersBySite[$preferredSite->getId()]) : [];
        $candidates = $strictSite ? $sameSite : array_merge($sameSite, $this->random->shuffleArray($this->members));
        foreach ($candidates as $member) {
            $id = $member->getId();
            $quotaOk = $forReservation
                ? ($this->activeReservations[$id] ?? 0) < $member->getPlan()->getMaxReservations()
                : ($this->openLoans[$id] ?? 0) < $member->getPlan()->getMaxLoans();
            if ($member !== $this->demo
                && MemberStatus::ACTIVE === $member->getStatus()
                && $member->getMembershipEndsAt() > $this->now
                && $this->debtAt($member, $at) < self::BLOCKING_DEBT_CENTS
                && $quotaOk
                && !isset($this->busyEditions[$id][$edition->getId()])) {
                return $member;
            }
        }

        return null;
    }

    /** Impayés d'un adhérent à une date donnée (une pénalité payée plus tard était due à cette date). */
    private function debtAt(Member $member, \DateTimeImmutable $at): int
    {
        $debt = 0;
        foreach ($this->penalties[$member->getId()] ?? [] as $penalty) {
            if ($penalty->getCreatedAt() <= $at && (!$penalty->isPaid() || $penalty->getPaidAt() > $at)) {
                $debt += $penalty->getAmountCents();
            }
        }

        return $debt;
    }

    // =========================================================================
    // Sélection des exemplaires des scénarios
    // =========================================================================

    /** @return list<Copy> */
    private function frenchEditionWithMostCopies(array $byEdition, string $title): array
    {
        $best = [];
        foreach ($byEdition as $copies) {
            $edition = $copies[0]->getEdition();
            if ($edition->getWork()->getTitle() === $title && 'fr' === $edition->getLanguage() && count($copies) > count($best)) {
                $best = $copies;
            }
        }

        return $best;
    }

    /** @return list<array{Copy, Copy}> éditions françaises à exactement deux exemplaires, œuvres assez populaires */
    private function frenchEditionsWithTwoCopies(array $byEdition, array $special): array
    {
        $pairs = [];
        foreach ($byEdition as $copies) {
            if (2 === count($copies) && 'fr' === $copies[0]->getEdition()->getLanguage() && $this->popularityOf($copies[0]) >= 2
                && !isset($special[$copies[0]->getId()]) && !isset($special[$copies[1]->getId()])) {
                $pairs[] = $copies;
            }
        }

        return $pairs;
    }

    /** @return list<Copy> exemplaires d'éditions françaises à plusieurs exemplaires, d'œuvres empruntées */
    private function popularCopies(array $byEdition, array $special): array
    {
        $pool = [];
        foreach ($byEdition as $copies) {
            if (count($copies) >= 3 && 'fr' === $copies[0]->getEdition()->getLanguage() && $this->popularityOf($copies[0]) >= 2) {
                foreach ($copies as $copy) {
                    if (!isset($special[$copy->getId()])) {
                        $pool[] = $copy;
                        break; // un seul exemplaire par édition
                    }
                }
            }
        }

        return $this->random->shuffleArray($pool);
    }

    // =========================================================================
    // Outils
    // =========================================================================

    private function popularityOf(Copy $copy): int
    {
        return $this->popularity[$copy->getEdition()->getWork()->getTitle()] ?? 1;
    }

    /** Édition française (ou DVD) : celles que le public emprunte le plus. */
    private function isMainLanguage(Copy $copy): bool
    {
        return 'fr' === $copy->getEdition()->getLanguage() || null === $copy->getEdition()->getIsbn();
    }

    private function otherSite(Site $site): Site
    {
        foreach ($this->sites as $other) {
            if ($other !== $site) {
                return $other;
            }
        }
        throw new \LogicException('Le réseau doit compter deux sites.');
    }

    /** Une heure d'ouverture (9 h – 18 h) le jour donné, jamais dans le futur. */
    private function at(\DateTimeImmutable $day): \DateTimeImmutable
    {
        $moment = $day->setTime($this->int(9, 18), $this->int(0, 59));

        return min($moment, $this->now->modify('-1 hour'));
    }

    private function int(int $min, int $max): int
    {
        return $this->random->getInt($min, max($min, $max));
    }

    /** @template T @param list<T> $items @return T */
    private function pick(array $items): mixed
    {
        return $items[$this->int(0, count($items) - 1)];
    }
}
