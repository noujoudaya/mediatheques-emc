<?php

namespace App\Enum;

enum PenaltyType: string
{
    case LATE = 'LATE';
    case LOST = 'LOST';
    case DAMAGED = 'DAMAGED';

    public function label(): string
    {
        return match ($this) {
            self::LATE => 'Retard',
            self::LOST => 'Perte',
            self::DAMAGED => 'Dégradation',
        };
    }
}
