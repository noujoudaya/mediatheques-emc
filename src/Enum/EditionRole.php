<?php

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Rôle d'un contributeur propre à une édition. */
enum EditionRole: string implements TranslatableInterface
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

    /** Libellé français affiché par Symfony (formulaires, EasyAdmin, filtre Twig |trans). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
