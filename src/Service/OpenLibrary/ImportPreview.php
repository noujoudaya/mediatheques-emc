<?php

namespace App\Service\OpenLibrary;

use App\Entity\Edition;

/** Résultat de l'aperçu : la notice Open Library et, si l'ISBN existe déjà, l'édition du catalogue et les écarts. */
final readonly class ImportPreview
{
    /** @param array<string, array{catalogue: ?string, openLibrary: ?string}> $differences */
    public function __construct(
        public BookData $book,
        public ?Edition $existing = null,
        public array $differences = [],
    ) {
    }

    public function isDuplicate(): bool
    {
        return null !== $this->existing;
    }
}
