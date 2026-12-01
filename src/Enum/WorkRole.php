<?php

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Rôle d'un contributeur au niveau de l'œuvre (indépendant de l'édition). */
enum WorkRole: string implements TranslatableInterface
{
    case AUTHOR = 'AUTHOR';
    case DIRECTOR = 'DIRECTOR';

    public function label(): string
    {
        return match ($this) {
            self::AUTHOR => 'Auteur',
            self::DIRECTOR => 'Réalisateur',
        };
    }

    /** Libellé français affiché par Symfony (formulaires, EasyAdmin, filtre Twig |trans). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
