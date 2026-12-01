<?php

namespace App\Enum;

/** Motif d'un transfert entre sites. */
enum TransferReason: string
{
    case RESERVATION = 'RESERVATION';
    case REBALANCE = 'REBALANCE';

    public function label(): string
    {
        return match ($this) {
            self::RESERVATION => 'Réservation',
            self::REBALANCE => 'Rééquilibrage',
        };
    }
}
