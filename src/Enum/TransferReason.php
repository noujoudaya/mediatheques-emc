<?php

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Motif d'un transfert entre sites. */
enum TransferReason: string implements TranslatableInterface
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

    /** Libellé français affiché par Symfony (formulaires, EasyAdmin, filtre Twig |trans). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
