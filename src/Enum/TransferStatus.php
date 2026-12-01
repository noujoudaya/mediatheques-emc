<?php

namespace App\Enum;

/** Un transfert part immédiatement (IN_TRANSIT) et se clôture à la réception. */
enum TransferStatus: string
{
    case IN_TRANSIT = 'IN_TRANSIT';
    case RECEIVED = 'RECEIVED';

    public function label(): string
    {
        return match ($this) {
            self::IN_TRANSIT => 'En transit',
            self::RECEIVED => 'Reçu',
        };
    }
}
