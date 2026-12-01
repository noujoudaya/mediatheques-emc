<?php

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Qualité des données d'une notice (une fiche importée incomplète reste « à vérifier »). */
enum EditionDataStatus: string implements TranslatableInterface
{
    case COMPLETE = 'COMPLETE';
    case TO_REVIEW = 'TO_REVIEW';

    public function label(): string
    {
        return match ($this) {
            self::COMPLETE => 'Complète',
            self::TO_REVIEW => 'À vérifier',
        };
    }

    /** Libellé français affiché par Symfony (formulaires, EasyAdmin, filtre Twig |trans). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
