<?php

namespace App\Service\OpenLibrary;

/** Notice renvoyée par Open Library, déjà nettoyée (DTO immuable, indépendant de Doctrine). */
final readonly class BookData
{
    /** @param list<string> $authors */
    public function __construct(
        public string $isbn,
        public string $title,
        public array $authors,
        public ?string $publisher,
        public ?int $year,
        public ?string $coverUrl,
        public ?string $olid,
    ) {
    }

    /** @return list<string> libellés français des champs absents (=> fiche « à vérifier ») */
    public function missingFields(): array
    {
        return array_keys(array_filter([
            'auteurs' => [] === $this->authors,
            'éditeur' => null === $this->publisher,
            'année' => null === $this->year,
            'couverture' => null === $this->coverUrl,
        ]));
    }

    public function isComplete(): bool
    {
        return [] === $this->missingFields();
    }
}
