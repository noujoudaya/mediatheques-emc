<?php

namespace App\DataFixtures;

use App\Entity\MembershipPlan;
use App\Entity\Site;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/** Les deux sites du réseau et les trois formules d'abonnement (docs/DECISIONS.md). */
class NetworkFixtures extends Fixture
{
    public const SITE_TALBORJT = 'site-talborjt';
    public const SITE_HAY_MOHAMMADI = 'site-hay-mohammadi';
    public const PLAN_DISCOVERY = 'plan-decouverte';
    public const PLAN_STANDARD = 'plan-standard';
    public const PLAN_PREMIUM = 'plan-premium';

    public function load(ObjectManager $manager): void
    {
        $sites = [
            self::SITE_TALBORJT => ['Médiathèque Talborjt', 'Quartier Talborjt, 80000 Agadir'],
            self::SITE_HAY_MOHAMMADI => ['Médiathèque Hay Mohammadi', 'Hay Mohammadi, 80000 Agadir'],
        ];
        foreach ($sites as $ref => [$name, $address]) {
            $site = (new Site())->setName($name)->setAddress($address);
            $manager->persist($site);
            $this->addReference($ref, $site);
        }

        // [nom, prêts max, durée (j), prolongations, réservations, amende/jour, cotisation] — montants en centimes.
        $plans = [
            self::PLAN_DISCOVERY => ['Découverte', 3, 21, 1, 2, 100, 5_000],
            self::PLAN_STANDARD => ['Standard', 5, 21, 2, 3, 100, 10_000],
            self::PLAN_PREMIUM => ['Premium', 10, 28, 3, 5, 100, 20_000],
        ];
        foreach ($plans as $ref => [$name, $maxLoans, $loanDays, $maxRenewals, $maxReservations, $dailyFine, $fee]) {
            $plan = (new MembershipPlan())
                ->setName($name)
                ->setMaxLoans($maxLoans)
                ->setLoanDays($loanDays)
                ->setMaxRenewals($maxRenewals)
                ->setMaxReservations($maxReservations)
                ->setDailyFineCents($dailyFine)
                ->setAnnualFeeCents($fee);
            $manager->persist($plan);
            $this->addReference($ref, $plan);
        }

        $manager->flush();
    }
}
