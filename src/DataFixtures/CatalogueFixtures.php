<?php

namespace App\DataFixtures;

use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\EditionContribution;
use App\Entity\Site;
use App\Entity\Work;
use App\Entity\WorkContribution;
use App\Enum\EditionDataStatus;
use App\Enum\EditionRole;
use App\Enum\WorkRole;
use App\Enum\WorkType;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Symfony\Component\Clock\ClockInterface;

use function Symfony\Component\String\u;

/**
 * Catalogue réel (data/catalogue.json, construit depuis Open Library par tools/catalogue/build.php) :
 * œuvres, contributeurs, éditions et environ 700 exemplaires répartis sur les deux sites.
 */
class CatalogueFixtures extends Fixture implements DependentFixtureInterface
{
    private const DATASET = __DIR__.'/data/catalogue.json';

    /** Nombre d'exemplaires d'une édition française selon la popularité de l'œuvre (0 à 5). */
    private const FRENCH_COPIES = [0 => [1, 1], 1 => [1, 2], 2 => [2, 3], 3 => [2, 4], 4 => [3, 5], 5 => [4, 6]];

    private Randomizer $random;

    /** @var array<string, Contributor> contributeurs dédoublonnés par nom normalisé */
    private array $contributors = [];

    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public function getDependencies(): array
    {
        return [NetworkFixtures::class];
    }

    /** @return list<array<string, mixed>> le jeu de données brut (aussi utilisé par CirculationFixtures) */
    public static function dataset(): array
    {
        return json_decode(file_get_contents(self::DATASET), true, flags: \JSON_THROW_ON_ERROR);
    }

    public function load(ObjectManager $manager): void
    {
        $this->random = new Randomizer(new Xoshiro256StarStar(2026));
        $now = $this->clock->now();
        $sites = [
            $this->getReference(NetworkFixtures::SITE_TALBORJT, Site::class),
            $this->getReference(NetworkFixtures::SITE_HAY_MOHAMMADI, Site::class),
        ];
        $barcode = 0;

        foreach (self::dataset() as $data) {
            $type = WorkType::from($data['type']);
            $work = (new Work())->setTitle($data['title'])->setType($type)->setSummary($data['summary']);
            foreach ($data['authors'] as $position => $name) {
                $work->addContribution((new WorkContribution())
                    ->setContributor($this->contributor($name, $manager))
                    ->setRole(WorkType::DVD === $type ? WorkRole::DIRECTOR : WorkRole::AUTHOR)
                    ->setPosition($position));
            }
            $manager->persist($work);

            foreach ($data['editions'] as $e) {
                $edition = (new Edition())
                    ->setWork($work)
                    ->setIsbn($e['isbn'])
                    ->setPublisher($e['publisher'])
                    ->setYear($e['year'])
                    ->setLanguage($e['language'])
                    ->setCoverUrl($e['coverUrl'])
                    ->setOlid($e['olid'])
                    // Une notice sans éditeur ou sans année reste « à vérifier » (DECISIONS, question 5).
                    ->setDataStatus(null !== $e['publisher'] && null !== $e['year'] ? EditionDataStatus::COMPLETE : EditionDataStatus::TO_REVIEW);
                $position = 0;
                foreach ([EditionRole::TRANSLATOR->value => $e['translators'], EditionRole::ILLUSTRATOR->value => $e['illustrators']] as $role => $names) {
                    foreach ($names as $name) {
                        $edition->addContribution((new EditionContribution())
                            ->setContributor($this->contributor($name, $manager))
                            ->setRole(EditionRole::from($role))
                            ->setPosition($position++));
                    }
                }
                $manager->persist($edition);

                // Exemplaires : plus nombreux pour les éditions françaises d'œuvres populaires.
                $count = 'fr' === $e['language'] || WorkType::DVD === $type
                    ? $this->random->getInt(...self::FRENCH_COPIES[$data['popularity']])
                    : 1;
                $priceCents = $this->replacementPrice($type);
                for ($i = 0; $i < $count; ++$i) {
                    $manager->persist((new Copy())
                        ->setEdition($edition)
                        ->setSite($sites[$this->random->getInt(0, 99) < 55 ? 0 : 1])
                        ->setBarcode(sprintf('MED%07d', ++$barcode))
                        ->setReplacementPriceCents($priceCents)
                        ->setAcquiredAt($this->acquiredAt($e['year'], $now)));
                }
            }
        }

        $manager->flush();
    }

    /** Une même personne n'est créée qu'une fois (« Eiichirō Oda » = « Eiichiro Oda »). */
    private function contributor(string $name, ObjectManager $manager): Contributor
    {
        $key = preg_replace('/[^a-z]/', '', u($name)->ascii()->lower()->toString());
        if (!isset($this->contributors[$key])) {
            $this->contributors[$key] = (new Contributor())->setFullName($name);
            $manager->persist($this->contributors[$key]);
        }

        return $this->contributors[$key];
    }

    /** Prix de remplacement en centimes, arrondi à 5 MAD. */
    private function replacementPrice(WorkType $type): int
    {
        [$min, $max] = match ($type) {
            WorkType::BOOK => [60, 250],
            WorkType::COMIC => [80, 200],
            WorkType::DVD => [100, 200],
        };

        return intdiv($this->random->getInt($min, $max), 5) * 5 * 100;
    }

    /** Date d'acquisition : pas avant la parution de l'édition, ni avant 8 ans, ni dans les 2 derniers mois. */
    private function acquiredAt(?int $year, \DateTimeImmutable $now): \DateTimeImmutable
    {
        $latest = $now->modify('-2 months');
        $earliest = max($now->modify('-8 years'), new \DateTimeImmutable(($year ?? 2000).'-01-01'));
        if ($earliest >= $latest) {
            $earliest = $latest->modify('-30 days');
        }

        return $earliest->setTimestamp($this->random->getInt($earliest->getTimestamp(), $latest->getTimestamp()))->setTime(0, 0);
    }
}
