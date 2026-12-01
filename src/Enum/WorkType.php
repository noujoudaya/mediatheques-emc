<?php

namespace App\Enum;

/** Type de document (porté par l'œuvre). */
enum WorkType: string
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
}
