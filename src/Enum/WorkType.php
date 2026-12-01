<?php

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Type de document (porté par l'œuvre). */
enum WorkType: string implements TranslatableInterface
{
    case BOOK = 'BOOK';
    case COMIC = 'COMIC';
    case DVD = 'DVD';

    public function label(): string
    {
        return match ($this) {
            self::BOOK => 'Livre',
            self::COMIC => 'Bande dessinée',
            self::DVD => 'DVD',
        };
    }

    /** Libellé français affiché par Symfony (formulaires, EasyAdmin, filtre Twig |trans). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
