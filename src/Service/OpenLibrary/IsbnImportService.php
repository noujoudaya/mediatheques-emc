<?php

namespace App\Service\OpenLibrary;

use App\Entity\Contributor;
use App\Entity\Edition;
use App\Entity\Work;
use App\Entity\WorkContribution;
use App\Enum\EditionDataStatus;
use App\Enum\WorkRole;
use App\Enum\WorkType;
use App\Exception\BusinessRuleException;
use App\Repository\ContributorRepository;
use App\Repository\EditionRepository;
use App\Repository\WorkRepository;
use App\Service\Transaction;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Création d'une fiche à l'unité depuis un ISBN : aperçu, puis création validée par le bibliothécaire.
 * Un ISBN déjà présent ne crée rien : on montre les écarts entre le catalogue et Open Library.
 */
final class IsbnImportService
{
    public function __construct(
        private readonly OpenLibraryClient $client,
        private readonly EditionRepository $editions,
        private readonly WorkRepository $works,
        private readonly ContributorRepository $contributors,
        private readonly EntityManagerInterface $em,
        private readonly Transaction $transaction,
    ) {
    }

    public function preview(string $input): ImportPreview
    {
        $isbn = Isbn::toIsbn13($input)
            ?? throw new BusinessRuleException(\sprintf('« %s » n\'est pas un ISBN valide (vérifiez les chiffres et la clé de contrôle).', trim($input)));

        $book = $this->client->findByIsbn($isbn)
            ?? throw new BusinessRuleException(\sprintf('Aucune notice trouvée sur Open Library pour l\'ISBN %s.', $isbn));

        $existing = $this->editions->findOneBy(['isbn' => $isbn]);

        return new ImportPreview($book, $existing, $existing ? $this->differences($existing, $book) : []);
    }

    public function create(string $input): Edition
    {
        $preview = $this->preview($input);
        if ($preview->isDuplicate()) {
            throw new BusinessRuleException(\sprintf('L\'ISBN %s est déjà au catalogue : aucune fiche créée.', $preview->book->isbn));
        }

        try {
            return $this->transaction->run(fn (): Edition => $this->persist($preview->book));
        } catch (UniqueConstraintViolationException) {
            // Deux bibliothécaires ont importé le même ISBN au même moment : la contrainte unique tranche.
            throw new BusinessRuleException(\sprintf('L\'ISBN %s est déjà au catalogue : aucune fiche créée.', $preview->book->isbn));
        }
    }

    private function persist(BookData $book): Edition
    {
        $edition = (new Edition())
            ->setWork($this->findOrCreateWork($book))
            ->setIsbn($book->isbn)
            ->setPublisher($book->publisher)
            ->setYear($book->year)
            ->setCoverUrl($book->coverUrl)
            ->setOlid($book->olid)
            ->setDataStatus($book->isComplete() ? EditionDataStatus::COMPLETE : EditionDataStatus::TO_REVIEW);
        $this->em->persist($edition);
        $this->em->flush();

        return $edition;
    }

    /** Une nouvelle édition d'une œuvre déjà connue (même titre, même premier auteur) s'y rattache (modèle FRBR). */
    private function findOrCreateWork(BookData $book): Work
    {
        foreach ($this->works->findBy(['title' => $book->title]) as $work) {
            if ([] === $book->authors || str_contains((string) $work->getAuthorsLabel(), $book->authors[0])) {
                return $work;
            }
        }

        // L'API ne distingue pas roman et BD : type « livre » par défaut, corrigible dans le back-office.
        $work = (new Work())->setTitle(mb_substr($book->title, 0, 255))->setType(WorkType::BOOK);
        foreach ($book->authors as $position => $name) {
            $contributor = $this->contributors->findOneBy(['fullName' => $name])
                ?? (new Contributor())->setFullName($name);
            $this->em->persist($contributor);
            $work->addContribution((new WorkContribution())
                ->setContributor($contributor)->setRole(WorkRole::AUTHOR)->setPosition($position));
        }
        $this->em->persist($work);

        return $work;
    }

    /** @return array<string, array{catalogue: ?string, openLibrary: ?string}> champs qui diffèrent */
    private function differences(Edition $edition, BookData $book): array
    {
        $pairs = [
            'Titre' => [$edition->getWork()?->getTitle(), $book->title],
            'Auteurs' => [$edition->getWork()?->getAuthorsLabel(), implode(', ', $book->authors) ?: null],
            'Éditeur' => [$edition->getPublisher(), $book->publisher],
            'Année' => [$edition->getYear() ? (string) $edition->getYear() : null, $book->year ? (string) $book->year : null],
        ];

        $differences = [];
        foreach ($pairs as $label => [$catalogue, $openLibrary]) {
            if (mb_strtolower(trim((string) $catalogue)) !== mb_strtolower(trim((string) $openLibrary))) {
                $differences[$label] = ['catalogue' => $catalogue, 'openLibrary' => $openLibrary];
            }
        }

        return $differences;
    }
}
