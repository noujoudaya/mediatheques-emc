<?php

namespace App\Tests\Controller;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\MembershipPlan;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\UserRole;
use App\Enum\WorkType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Parcours adhérent depuis l'interface : réserver, prolonger (rollback après chaque test). */
final class MemberUiTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Site $site;
    private MembershipPlan $plan;
    private int $n = 0;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->site = $this->save((new Site())->setName('Médiathèque Talborjt')->setAddress('Agadir'));
        $this->plan = $this->save((new MembershipPlan())->setName('Standard')->setMaxLoans(5)->setLoanDays(21)->setMaxRenewals(2)->setMaxReservations(3));
    }

    public function test_un_adherent_reserve_un_document_emprunte_depuis_la_fiche(): void
    {
        $copy = $this->copy(CopyStatus::ON_LOAN);
        $member = $this->member();
        $this->client->loginUser($member->getUser());

        $this->client->request('GET', '/catalogue/'.$copy->getEdition()->getId());
        $this->client->submitForm('Réserver', ['pickupSite' => (string) $this->site->getId()]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-success', 'Réservation enregistrée : retrait à Médiathèque Talborjt.');
        $reservation = $this->em->getRepository(Reservation::class)->findOneBy(['member' => $member]);
        self::assertSame(ReservationStatus::WAITING, $reservation->getStatus());
    }

    public function test_reservation_refusee_affiche_le_message_de_la_regle_en_francais(): void
    {
        $copy = $this->copy(CopyStatus::AVAILABLE); // disponible en rayon au site de retrait
        $this->client->loginUser($this->member()->getUser());

        $this->client->request('GET', '/catalogue/'.$copy->getEdition()->getId());
        $this->client->submitForm('Réserver', ['pickupSite' => (string) $this->site->getId()]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-danger', 'Un exemplaire est disponible en rayon à Médiathèque Talborjt : empruntez-le directement.');
        self::assertSame(0, $this->em->getRepository(Reservation::class)->count([]));
    }

    public function test_un_visiteur_ne_peut_pas_reserver(): void
    {
        $copy = $this->copy(CopyStatus::ON_LOAN);

        $this->client->request('POST', '/catalogue/'.$copy->getEdition()->getId().'/reserver', ['pickupSite' => $this->site->getId()]);

        self::assertResponseRedirects('/login');
    }

    // --- Outils -----------------------------------------------------------------------

    private function member(): Member
    {
        ++$this->n;
        $user = (new User())->setEmail("adherent{$this->n}@test.ma")->setRoles([UserRole::MEMBER->value])->setPassword('x');

        return $this->save((new Member())->setUser($user)->setPlan($this->plan)->setHomeSite($this->site)
            ->setCardNumber("UI-{$this->n}")->setFirstName('Salma')->setLastName('Test')
            ->setMembershipEndsAt(new \DateTimeImmutable('+1 year')));
    }

    private function copy(CopyStatus $status): Copy
    {
        ++$this->n;
        $work = $this->save((new Work())->setTitle("Livre {$this->n}")->setType(WorkType::BOOK));
        $edition = $this->save((new Edition())->setWork($work)->setLanguage('fr'));

        return $this->save((new Copy())->setEdition($edition)->setSite($this->site)->setBarcode("UI{$this->n}")
            ->setStatus($status)->setReplacementPriceCents(10_000)->setAcquiredAt(new \DateTimeImmutable('2026-01-01')));
    }

    private function loan(Member $member, Copy $copy, string $loanedAt = '-3 days'): Loan
    {
        $at = new \DateTimeImmutable($loanedAt);

        return $this->save((new Loan())->setMember($member)->setCopy($copy)->setLoanedAt($at)->setDueAt($at->modify('+21 days')));
    }

    /** @template T of object @param T $entity @return T */
    private function save(object $entity): object
    {
        $this->em->persist($entity);
        $this->em->flush();

        return $entity;
    }
}
