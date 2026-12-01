<?php

namespace App\Enum;

/** Rôle d'un contributeur propre à une édition. */
enum EditionRole: string
{
    case TRANSLATOR = 'TRANSLATOR';
    case ILLUSTRATOR = 'ILLUSTRATOR';

    public function label(): string
    {
        return match ($this) {
            self::TRANSLATOR => 'Traducteur',
            self::ILLUSTRATOR => 'Illustrateur',
        };
    }
}
