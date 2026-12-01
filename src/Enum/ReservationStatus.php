<?php

namespace App\Enum;

/** Cycle de vie d'une réservation (voir docs/MODELE.md § Cycles de vie). */
enum ReservationStatus: string
{
    case WAITING = 'WAITING';
    case READY = 'READY';
    case FULFILLED = 'FULFILLED';
    case CANCELLED = 'CANCELLED';
    case EXPIRED = 'EXPIRED';

    /** Une réservation active occupe une place dans la file (et la clé active_key). */
    public function isActive(): bool
    {
        return self::WAITING === $this || self::READY === $this;
    }

    public function label(): string
    {
        return match ($this) {
            self::WAITING => 'En attente',
            self::READY => 'Disponible au retrait',
            self::FULFILLED => 'Honorée',
            self::CANCELLED => 'Annulée',
            self::EXPIRED => 'Expirée',
        };
    }
}
