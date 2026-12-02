<?php

namespace App\Tests\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\MembershipPlan;
use App\Entity\Penalty;
use App\Entity\Site;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\CopyStatus;
use App\Enum\MemberStatus;
use App\Enum\PenaltyType;
use App\Enum\WorkType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Base des tests de règles métier : base de test réelle (MySQL), rollback après chaque test
 * (dama/doctrine-test-bundle), horloge figée (MockClock) au 15/06/2026 à 10 h.
 */
abstract class BusinessTestCase extends KernelTestCase
{
    protected EntityManagerInterface $em;
    protected MockClock $clock;
    protected Site $site;
    protected Site $otherSite;
    /** Formule « Standard » : 5 prêts, 21 jours, 2 prolongations, 3 réservations, 1 MAD/jour. */
    protected MembershipPlan $plan;
    private int $sequence = 0;

    protected function setUp(): void
    {
        self::bootKernel();
        // Fuseau de l'application (Africa/Casablanca) : MockClock serait en UTC par défaut.
        $this->clock = new MockClock('2026-06-15 10:00:00', date_default_timezone_get());
        static::getContainer()->set('clock', $this->clock); // remplace l'horloge système pour tous les services
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $this->site = $this->persist((new Site())->setName('Talborjt')->setAddress('Agadir'));
        $this->otherSite = $this->persist((new Site())->setName('Hay Mohammadi')->setAddress('Agadir'));
        $this->plan = $this->persist((new MembershipPlan())->setName('Standard')->setMaxLoans(5)->setLoanDays(21)
            ->setMaxRenewals(2)->setMaxReservations(3)->setDailyFineCents(100));
        $this->em->flush();
    }

    protected function member(?MembershipPlan $plan = null, ?Site $home = null): Member
    {
        $n = ++$this->sequence;
        $member = (new Member())
            ->setUser((new User())->setEmail("adherent$n@test.ma")->setPassword('x'))
            ->setPlan($plan ?? $this->plan)->setHomeSite($home ?? $this->site)
            ->setCardNumber("TST-$n")->setFirstName('Prénom')->setLastName("Nom$n")
            ->setMembershipEndsAt(new \DateTimeImmutable('2027-01-01'))->setStatus(MemberStatus::ACTIVE);
        $this->persist($member);
        $this->em->flush();

        return $member;
    }

    protected function edition(): Edition
    {
        $work = $this->persist((new Work())->setTitle('Œuvre '.++$this->sequence)->setType(WorkType::BOOK));
        $edition = $this->persist((new Edition())->setWork($work)->setLanguage('fr'));
        $this->em->flush();

        return $edition;
    }

    protected function copy(?Edition $edition = null, ?Site $site = null, CopyStatus $status = CopyStatus::AVAILABLE, int $priceCents = 10_000): Copy
    {
        $copy = $this->persist((new Copy())->setEdition($edition ?? $this->edition())->setSite($site ?? $this->site)
            ->setBarcode('TST'.++$this->sequence)->setStatus($status)->setReplacementPriceCents($priceCents)
            ->setAcquiredAt(new \DateTimeImmutable('2026-01-01')));
        $this->em->flush();

        return $copy;
    }

    protected function unpaidPenalty(Member $member, int $amountCents): void
    {
        $this->persist((new Penalty())->setMember($member)->setType(PenaltyType::LATE)
            ->setAmountCents($amountCents)->setCreatedAt($this->clock->now()));
        $this->em->flush();
    }

    /** @template T of object @param T $entity @return T */
    protected function persist(object $entity): object
    {
        $this->em->persist($entity);

        return $entity;
    }
}
