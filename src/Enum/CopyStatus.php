<?php

namespace App\Enum;

/** Cycle de vie d'un exemplaire (voir docs/MODELE.md § Cycles de vie). */
enum CopyStatus: string
{
    case AVAILABLE = 'AVAILABLE';
    case ON_LOAN = 'ON_LOAN';
    case ON_HOLD = 'ON_HOLD';
    case IN_TRANSIT = 'IN_TRANSIT';
    case LOST = 'LOST';
    case DAMAGED = 'DAMAGED';

    public function label(): string
    {
        return match ($this) {
            self::AVAILABLE => 'Disponible',
            self::ON_LOAN => 'En prêt',
            self::ON_HOLD => 'Mis de côté',
            self::IN_TRANSIT => 'En transit',
            self::LOST => 'Perdu',
            self::DAMAGED => 'Abîmé',
        };
    }
}
