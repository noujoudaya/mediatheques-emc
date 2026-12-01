<?php

namespace App\DataFixtures;

use App\Entity\Member;
use App\Entity\MembershipPlan;
use App\Entity\Site;
use App\Entity\User;
use App\Enum\MemberStatus;
use App\Enum\UserRole;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

use function Symfony\Component\String\u;

/**
 * Comptes de démonstration (admin, bibliothécaire, adhérent) et 150 adhérents.
 * Tous les mots de passe de démonstration sont « demo1234 ».
 */
class AccountFixtures extends Fixture implements DependentFixtureInterface
{
    public const DEMO_PASSWORD = 'demo1234';
    public const DEMO_MEMBER = 'member-demo';
    public const MEMBER_COUNT = 150;

    private const MOROCCAN_FIRST_NAMES = [
        'Youssef', 'Amine', 'Hamza', 'Mehdi', 'Omar', 'Ayoub', 'Anas', 'Ilyas', 'Othmane', 'Reda', 'Karim', 'Rachid',
        'Mohamed', 'Hassan', 'Said', 'Brahim', 'Lahcen', 'Abdellah', 'Yassine', 'Zakaria', 'Badr', 'Soufiane',
        'Fatima Zahra', 'Khadija', 'Salma', 'Imane', 'Meryem', 'Hajar', 'Sara', 'Nour', 'Aya', 'Kawtar', 'Houda',
        'Zineb', 'Asmae', 'Ghita', 'Loubna', 'Naima', 'Aicha', 'Rim', 'Hiba', 'Siham', 'Najat', 'Ikram', 'Dounia',
    ];
    private const MOROCCAN_LAST_NAMES = [
        'Alaoui', 'Benjelloun', 'El Idrissi', 'Tazi', 'Bennani', 'Amrani', 'Ouazzani', 'Berrada', 'Chraibi', 'Lahlou',
        'Ait Lahcen', 'Ait Ouarab', 'Oubella', 'Bouzid', 'El Fassi', 'Benali', 'Ziani', 'Haddaoui', 'Naciri', 'Kettani',
        'Sebti', 'El Amrani', 'Moutaouakil', 'Ouchen', 'Akdim', 'Boutaleb', 'Id Belkacem', 'Ait Baha', 'Amzil', 'Oufkir',
        'Lamrani', 'Belhaj', 'Hamdouchi', 'Errafii', 'Bakkali', 'Azzouzi', 'Messaoudi', 'Taoufik', 'Ouhammou', 'Agourram',
    ];

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly ClockInterface $clock,
    ) {
    }

    public function getDependencies(): array
    {
        return [NetworkFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create('fr_FR');
        $faker->seed(2026); // mêmes données à chaque chargement
        $today = $this->clock->now()->setTime(0, 0);

        // Le hachage est volontairement lent (bcrypt/argon) : on hache une seule fois
        // et on réutilise le même hash pour tous les comptes de démonstration.
        $hash = $this->passwordHasher->hashPassword(new User(), self::DEMO_PASSWORD);

        $talborjt = $this->getReference(NetworkFixtures::SITE_TALBORJT, Site::class);
        $hayMohammadi = $this->getReference(NetworkFixtures::SITE_HAY_MOHAMMADI, Site::class);
        $plans = [
            $this->getReference(NetworkFixtures::PLAN_DISCOVERY, MembershipPlan::class),
            $this->getReference(NetworkFixtures::PLAN_STANDARD, MembershipPlan::class),
            $this->getReference(NetworkFixtures::PLAN_PREMIUM, MembershipPlan::class),
        ];

        // --- Personnel (comptes sans fiche adhérent) ---------------------------
        $manager->persist($this->user('admin@demo.ma', [UserRole::ADMIN, UserRole::LIBRARIAN], $hash));
        $manager->persist($this->user('biblio@demo.ma', [UserRole::LIBRARIAN], $hash));

        // --- Adhérent de démonstration --------------------------------------------
        $cardSequence = ['TAL' => 0, 'HAM' => 0];
        $demo = (new Member())
            ->setUser($this->user('adherent@demo.ma', [UserRole::MEMBER], $hash))
            ->setFirstName('Salma')
            ->setLastName('Benali')
            ->setPlan($plans[1]) // Standard : 5 prêts, 21 jours, 3 réservations
            ->setHomeSite($talborjt)
            ->setCardNumber($this->nextCardNumber('TAL', $cardSequence))
            ->setMembershipEndsAt($today->modify('+8 months'));
        $manager->persist($demo->getUser());
        $manager->persist($demo);
        $this->addReference(self::DEMO_MEMBER, $demo);

        // --- Adhérents générés ----------------------------------------------------
        for ($i = 2; $i <= self::MEMBER_COUNT; ++$i) {
            // Trois adhérents sur quatre portent un nom marocain, les autres un nom généré (fr_FR).
            if ($faker->boolean(75)) {
                $firstName = $faker->randomElement(self::MOROCCAN_FIRST_NAMES);
                $lastName = $faker->randomElement(self::MOROCCAN_LAST_NAMES);
            } else {
                $firstName = $faker->firstName();
                $lastName = $faker->lastName();
            }
            $site = $faker->boolean(55) ? $talborjt : $hayMohammadi;
            $plan = $faker->randomElement([$plans[0], $plans[0], $plans[1], $plans[1], $plans[1], $plans[2]]);

            // ~8 % d'abonnements expirés, ~4 % de comptes suspendus : utiles pour tester les blocages.
            $endsAt = $faker->boolean(8)
                ? $today->modify('-'.$faker->numberBetween(1, 120).' days')
                : $today->modify('+'.$faker->numberBetween(5, 360).' days');
            $status = $faker->boolean(4) ? MemberStatus::SUSPENDED : MemberStatus::ACTIVE;

            // Domaine example.org : réservé à la documentation, aucun courriel réel.
            $email = sprintf('%s.%s.%d@example.org', u($firstName)->ascii()->lower()->replace(' ', '-'), u($lastName)->ascii()->lower()->replace(' ', '-'), $i);

            $member = (new Member())
                ->setUser($this->user($email, [UserRole::MEMBER], $hash))
                ->setFirstName($firstName)
                ->setLastName($lastName)
                ->setPlan($plan)
                ->setHomeSite($site)
                ->setCardNumber($this->nextCardNumber($site === $talborjt ? 'TAL' : 'HAM', $cardSequence))
                ->setMembershipEndsAt($endsAt)
                ->setStatus($status);
            $manager->persist($member->getUser());
            $manager->persist($member);
        }

        $manager->flush();
    }

    /** @param list<UserRole> $roles */
    private function user(string $email, array $roles, string $hash): User
    {
        return (new User())
            ->setEmail($email)
            ->setRoles(array_map(fn (UserRole $r) => $r->value, $roles))
            ->setPassword($hash);
    }

    /** @param array<string, int> $sequence */
    private function nextCardNumber(string $prefix, array &$sequence): string
    {
        return sprintf('%s-%05d', $prefix, ++$sequence[$prefix]);
    }
}
