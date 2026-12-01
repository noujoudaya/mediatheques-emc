<?php

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Un transfert part immédiatement (IN_TRANSIT) et se clôture à la réception. */
enum TransferStatus: string implements TranslatableInterface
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

    /** Libellé français affiché par Symfony (formulaires, EasyAdmin, filtre Twig |trans). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
