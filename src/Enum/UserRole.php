<?php

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Rôles applicatifs. Symfony stocke les rôles sous forme de chaînes (colonne JSON) :
 * l'enum évite les fautes de frappe dans le code (UserRole::LIBRARIAN->value).
 */
enum UserRole: string implements TranslatableInterface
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

    /** Libellé français affiché par Symfony (formulaires, EasyAdmin, filtre Twig |trans). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
