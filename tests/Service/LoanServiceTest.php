<?php

namespace App\Tests\Service;

use App\Entity\Penalty;
use App\Enum\CopyStatus;
use App\Enum\MemberStatus;
use App\Enum\ReservationStatus;
use App\Exception\BusinessRuleException;
use App\Service\LoanService;
use App\Service\ReservationService;

final class LoanServiceTest extends BusinessTestCase
{
    private LoanService $loans;
    private ReservationService $reservations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loans = static::getContainer()->get(LoanService::class);
        $this->reservations = static::getContainer()->get(ReservationService::class);
    }

    // --- Emprunt ------------------------------------------------------------------

    public function test_emprunt_cree_un_pret_avec_l_echeance_de_la_formule(): void
    {
        $copy = $this->copy();
        $loan = $this->loans->borrow($this->member(), $copy);

        self::assertEquals(new \DateTimeImmutable('2026-07-06 10:00:00'), $loan->getDueAt()); // + 21 jours
        self::assertSame(CopyStatus::ON_LOAN, $copy->getStatus());
        self::assertSame($copy, $loan->getActiveCopy());
    }

    public function test_emprunt_refuse_au_dela_du_quota_de_la_formule(): void
    {
        $member = $this->member();
        for ($i = 0; $i < 5; ++$i) {
            $this->loans->borrow($member, $this->copy());
        }

        $this->expectExceptionObject(new BusinessRuleException('Quota atteint : 5 prêts simultanés pour la formule Standard.'));
        $this->loans->borrow($member, $this->copy());
    }

    public function test_emprunt_refuse_si_l_abonnement_a_expire(): void
    {
        $member = $this->member()->setMembershipEndsAt(new \DateTimeImmutable('2026-06-14'));

        $this->expectExceptionMessage("L'abonnement de cet adhérent a expiré le 14/06/2026.");
        $this->loans->borrow($member, $this->copy());
    }

    public function test_emprunt_accepte_le_dernier_jour_de_l_abonnement(): void
    {
        $member = $this->member()->setMembershipEndsAt(new \DateTimeImmutable('2026-06-15'));

        self::assertNotNull($this->loans->borrow($member, $this->copy())->getId());
    }

    public function test_emprunt_refuse_si_le_compte_est_suspendu(): void
    {
        $member = $this->member()->setStatus(MemberStatus::SUSPENDED);
        $this->em->flush();

        $this->expectExceptionMessage('Le compte de cet adhérent est suspendu.');
        $this->loans->borrow($member, $this->copy());
    }

    public function test_emprunt_refuse_a_partir_de_20_mad_d_impayes(): void
    {
        $member = $this->member();
        $this->unpaidPenalty($member, 2_000);

        $this->expectExceptionMessage('Pénalités impayées : 20,00 MAD (blocage à partir de 20,00 MAD).');
        $this->loans->borrow($member, $this->copy());
    }

    public function test_emprunt_accepte_avec_19_99_mad_d_impayes(): void
    {
        $member = $this->member();
        $this->unpaidPenalty($member, 1_999);

        self::assertNotNull($this->loans->borrow($member, $this->copy())->getId());
    }

    public function test_emprunt_refuse_un_exemplaire_deja_en_pret(): void
    {
        $copy = $this->copy();
        $this->loans->borrow($this->member(), $copy);

        $this->expectExceptionMessage("Cet exemplaire n'est pas disponible (statut : En prêt).");
        $this->loans->borrow($this->member(), $copy);
    }

    public function test_exemplaire_mis_de_cote_refuse_a_un_autre_adherent_et_accorde_au_reservant(): void
    {
        [$copy, $reserver] = $this->copyOnHoldFor();

        try {
            $this->loans->borrow($this->member(), $copy);
            self::fail('Un autre adhérent ne doit pas pouvoir emprunter un exemplaire mis de côté.');
        } catch (BusinessRuleException $e) {
            self::assertSame('Cet exemplaire est mis de côté pour un autre adhérent.', $e->getMessage());
        }

        $this->loans->borrow($reserver, $copy);
        self::assertSame(CopyStatus::ON_LOAN, $copy->getStatus());
        self::assertSame(ReservationStatus::FULFILLED, $this->reservations()->findOneBy(['member' => $reserver])->getStatus());
    }

    // --- Retour -------------------------------------------------------------------

    public function test_retour_a_l_heure_sans_penalite_et_exemplaire_disponible(): void
    {
        $copy = $this->copy();
        $this->loans->borrow($this->member(), $copy);
        $this->clock->modify('+21 days');

        $loan = $this->loans->return($copy);

        self::assertTrue($loan->isReturned());
        self::assertNull($loan->getActiveCopy());
        self::assertSame(CopyStatus::AVAILABLE, $copy->getStatus());
        self::assertSame(0, $this->em->getRepository(Penalty::class)->count([]));
    }

    public function test_retour_en_retard_penalite_jours_de_retard_fois_tarif(): void
    {
        $copy = $this->copy();
        $this->loans->borrow($this->member(), $copy);
        $this->clock->modify('+24 days'); // 3 jours de retard

        $this->loans->return($copy);

        $penalty = $this->em->getRepository(Penalty::class)->findOneBy([]);
        self::assertSame(300, $penalty->getAmountCents());
    }

    public function test_jour_de_retard_entame_est_du(): void
    {
        $copy = $this->copy();
        $this->loans->borrow($this->member(), $copy);
        $this->clock->modify('+21 days 1 hour');

        $this->loans->return($copy);

        self::assertSame(100, $this->em->getRepository(Penalty::class)->findOneBy([])->getAmountCents());
    }

    public function test_penalite_de_retard_plafonnee_au_prix_de_remplacement(): void
    {
        $copy = $this->copy(priceCents: 5_000);
        $this->loans->borrow($this->member(), $copy);
        $this->clock->modify('+121 days'); // 100 jours de retard = 100 MAD > 50 MAD

        $this->loans->return($copy);

        self::assertSame(5_000, $this->em->getRepository(Penalty::class)->findOneBy([])->getAmountCents());
    }

    public function test_retour_sert_le_premier_de_la_file_et_le_met_de_cote_5_jours(): void
    {
        $copy = $this->copy();
        $this->loans->borrow($this->member(), $copy);
        $first = $this->reservations->reserve($this->member(), $copy->getEdition(), $this->site);
        $this->clock->modify('+1 hour');
        $second = $this->reservations->reserve($this->member(), $copy->getEdition(), $this->site);
        $this->clock->modify('+2 days');

        $this->loans->return($copy);

        self::assertSame(CopyStatus::ON_HOLD, $copy->getStatus());
        self::assertSame(ReservationStatus::READY, $first->getStatus());
        self::assertSame($copy, $first->getAssignedCopy());
        self::assertEquals(new \DateTimeImmutable('2026-06-22 11:00:00'), $first->getHoldUntil());
        self::assertSame(ReservationStatus::WAITING, $second->getStatus());
    }

    public function test_retour_d_un_exemplaire_sans_pret_refuse(): void
    {
        $this->expectExceptionMessage('Aucun prêt en cours pour cet exemplaire.');
        $this->loans->return($this->copy());
    }

    // --- Prolongation -------------------------------------------------------------

    public function test_prolongation_ajoute_la_duree_de_la_formule(): void
    {
        $loan = $this->loans->borrow($this->member(), $this->copy());
        $this->clock->modify('+10 days');

        $this->loans->renew($loan);

        self::assertEquals(new \DateTimeImmutable('2026-07-27 10:00:00'), $loan->getDueAt()); // 06/07 + 21 j
        self::assertSame(1, $loan->getRenewalCount());
    }

    public function test_prolongation_refusee_si_une_reservation_attend(): void
    {
        $copy = $this->copy();
        $loan = $this->loans->borrow($this->member(), $copy);
        $this->reservations->reserve($this->member(), $copy->getEdition(), $this->site);

        $this->expectExceptionMessage('Un autre adhérent attend ce document : la prolongation est refusée.');
        $this->loans->renew($loan);
    }

    public function test_prolongation_refusee_si_le_pret_est_en_retard(): void
    {
        $loan = $this->loans->borrow($this->member(), $this->copy());
        $this->clock->modify('+22 days');

        $this->expectExceptionMessage('Ce prêt est en retard : la prolongation est impossible.');
        $this->loans->renew($loan);
    }

    public function test_prolongation_refusee_au_dela_du_maximum_de_la_formule(): void
    {
        $loan = $this->loans->borrow($this->member(), $this->copy());
        $this->loans->renew($loan);
        $this->loans->renew($loan);

        $this->expectExceptionMessage('Nombre maximal de prolongations atteint (2 pour la formule Standard).');
        $this->loans->renew($loan);
    }

    /** @return array{\App\Entity\Copy, \App\Entity\Member} un exemplaire mis de côté (READY) et son réservant */
    private function copyOnHoldFor(): array
    {
        $copy = $this->copy();
        $this->loans->borrow($this->member(), $copy);
        $reserver = $this->member();
        $this->reservations->reserve($reserver, $copy->getEdition(), $this->site);
        $this->loans->return($copy);

        return [$copy, $reserver];
    }

    private function reservations(): \Doctrine\Persistence\ObjectRepository
    {
        return $this->em->getRepository(\App\Entity\Reservation::class);
    }
}
