<?php

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum PenaltyType: string implements TranslatableInterface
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

    /** Libellé français affiché par Symfony (formulaires, EasyAdmin, filtre Twig |trans). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
