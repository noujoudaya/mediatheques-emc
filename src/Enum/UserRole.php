<?php

namespace App\Enum;

/**
 * Rôles applicatifs. Symfony stocke les rôles sous forme de chaînes (colonne JSON) :
 * l'enum évite les fautes de frappe dans le code (UserRole::LIBRARIAN->value).
 */
enum UserRole: string
{
    case MEMBER = 'ROLE_MEMBER';
    case LIBRARIAN = 'ROLE_LIBRARIAN';
    case ADMIN = 'ROLE_ADMIN';

    public function label(): string
    {
        return match ($this) {
            self::MEMBER => 'Adhérent',
            self::LIBRARIAN => 'Bibliothécaire',
            self::ADMIN => 'Administrateur',
        };
    }
}
