<?php

namespace App\Enum;

/** Qualité des données d'une notice (une fiche importée incomplète reste « à vérifier »). */
enum EditionDataStatus: string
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
}
