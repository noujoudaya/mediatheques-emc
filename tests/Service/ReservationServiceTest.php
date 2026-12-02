<?php

namespace App\Tests\Service;

use App\Entity\Copy;
use App\Entity\Reservation;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Service\LoanService;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class ReservationServiceTest extends BusinessTestCase
{
    private LoanService $loans;
    private ReservationService $reservations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loans = static::getContainer()->get(LoanService::class);
        $this->reservations = static::getContainer()->get(ReservationService::class);
    }

    // --- Réserver -----------------------------------------------------------------

    public function test_reservation_creee_en_attente_quand_aucun_exemplaire_n_est_disponible(): void
    {
        $copy = $this->borrowedCopy();

        $reservation = $this->reservations->reserve($this->member(), $copy->getEdition(), $this->site);

        self::assertSame(ReservationStatus::WAITING, $reservation->getStatus());
        self::assertNotNull($reservation->getActiveKey());
    }

    public function test_reservation_refusee_si_un_exemplaire_est_disponible_au_site_de_retrait(): void
    {
        $copy = $this->copy();

        $this->expectExceptionMessage('Un exemplaire est disponible en rayon à Talborjt : empruntez-le directement.');
        $this->reservations->reserve($this->member(), $copy->getEdition(), $this->site);
    }

    public function test_reservation_refusee_au_dela_du_quota_de_la_formule(): void
    {
        $member = $this->member();
        for ($i = 0; $i < 3; ++$i) {
            $this->reservations->reserve($member, $this->borrowedCopy()->getEdition(), $this->site);
        }

        $this->expectExceptionMessage('Quota de réservations atteint : 3 pour la formule Standard.');
        $this->reservations->reserve($member, $this->borrowedCopy()->getEdition(), $this->site);
    }

    public function test_reservation_refusee_en_double_pour_la_meme_edition(): void
    {
        $member = $this->member();
        $edition = $this->borrowedCopy()->getEdition();
        $this->reservations->reserve($member, $edition, $this->site);

        $this->expectExceptionMessage('Cet adhérent a déjà une réservation en cours pour ce document.');
        $this->reservations->reserve($member, $edition, $this->otherSite);
    }

    public function test_reservation_refusee_si_l_adherent_est_bloque_par_ses_impayes(): void
    {
        $member = $this->member();
        $this->unpaidPenalty($member, 2_500);

        $this->expectExceptionMessage('Pénalités impayées : 25,00 MAD (blocage à partir de 20,00 MAD).');
        $this->reservations->reserve($member, $this->borrowedCopy()->getEdition(), $this->site);
    }

    // --- Annuler ------------------------------------------------------------------

    public function test_annulation_d_une_reservation_en_attente(): void
    {
        $reservation = $this->reservations->reserve($this->member(), $this->borrowedCopy()->getEdition(), $this->site);

        $this->reservations->cancel($reservation);

        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertNull($reservation->getActiveKey());
    }

    public function test_annulation_d_une_mise_de_cote_sert_le_suivant(): void
    {
        $copy = $this->borrowedCopy();
        $first = $this->reservations->reserve($this->member(), $copy->getEdition(), $this->site);
        $this->clock->modify('+1 minute');
        $second = $this->reservations->reserve($this->member(), $copy->getEdition(), $this->site);
        $this->loans->return($copy); // le premier est servi

        $this->reservations->cancel($first);

        self::assertSame(ReservationStatus::READY, $second->getStatus());
        self::assertSame(CopyStatus::ON_HOLD, $copy->getStatus());
    }

    public function test_annulation_d_une_reservation_deja_close_refusee(): void
    {
        $reservation = $this->reservations->reserve($this->member(), $this->borrowedCopy()->getEdition(), $this->site);
        $this->reservations->cancel($reservation);

        $this->expectExceptionMessage('Cette réservation est déjà clôturée.');
        $this->reservations->cancel($reservation);
    }

    // --- Expiration des mises de côté ---------------------------------------------

    public function test_mise_de_cote_expiree_l_exemplaire_va_au_suivant_dans_la_file(): void
    {
        $copy = $this->borrowedCopy();
        $first = $this->reservations->reserve($this->member(), $copy->getEdition(), $this->site);
        $this->clock->modify('+1 minute');
        $second = $this->reservations->reserve($this->member(), $copy->getEdition(), $this->site);
        $this->loans->return($copy);
        $this->clock->modify('+5 days 1 minute');

        self::assertSame(1, $this->reservations->expireOverdueHolds());
        self::assertSame(ReservationStatus::EXPIRED, $first->getStatus());
        self::assertSame(ReservationStatus::READY, $second->getStatus());
        self::assertSame(CopyStatus::ON_HOLD, $copy->getStatus());
    }

    public function test_mise_de_cote_expiree_sans_suivant_l_exemplaire_redevient_disponible(): void
    {
        $copy = $this->borrowedCopy();
        $reservation = $this->reservations->reserve($this->member(), $copy->getEdition(), $this->site);
        $this->loans->return($copy);
        $this->clock->modify('+6 days');

        $this->reservations->expireOverdueHolds();

        self::assertSame(ReservationStatus::EXPIRED, $reservation->getStatus());
        self::assertSame(CopyStatus::AVAILABLE, $copy->getStatus());
    }

    public function test_mise_de_cote_dans_le_delai_n_expire_pas(): void
    {
        $copy = $this->borrowedCopy();
        $reservation = $this->reservations->reserve($this->member(), $copy->getEdition(), $this->site);
        $this->loans->return($copy);
        $this->clock->modify('+4 days 23 hours');

        self::assertSame(0, $this->reservations->expireOverdueHolds());
        self::assertSame(ReservationStatus::READY, $reservation->getStatus());
    }

    public function test_commande_app_reservations_expire(): void
    {
        $copy = $this->borrowedCopy();
        $this->reservations->reserve($this->member(), $copy->getEdition(), $this->site);
        $this->loans->return($copy);
        $this->clock->modify('+6 days');

        $tester = new CommandTester((new Application(self::$kernel))->find('app:reservations:expire'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 réservation(s) expirée(s).', $tester->getDisplay());
        self::assertSame(1, $this->em->getRepository(Reservation::class)->count(['status' => ReservationStatus::EXPIRED]));
    }

    /** Un exemplaire au site Talborjt, emprunté : son édition n'a plus d'exemplaire disponible. */
    private function borrowedCopy(): Copy
    {
        $copy = $this->copy();
        $this->loans->borrow($this->member(), $copy);

        return $copy;
    }
}
