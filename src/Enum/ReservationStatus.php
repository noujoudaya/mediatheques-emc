<?php

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Cycle de vie d'une réservation (voir docs/MODELE.md § Cycles de vie). */
enum ReservationStatus: string implements TranslatableInterface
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

    /** Libellé français affiché par Symfony (formulaires, EasyAdmin, filtre Twig |trans). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
