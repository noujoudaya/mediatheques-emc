<?php

namespace App\Enum;

/** Rôle d'un contributeur au niveau de l'œuvre (indépendant de l'édition). */
enum WorkRole: string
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
}
