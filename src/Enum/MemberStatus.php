<?php

namespace App\Enum;

/** Statut administratif d'un adhérent (un compte suspendu ne peut plus emprunter). */
enum MemberStatus: string
{
    case ACTIVE = 'ACTIVE';
    case SUSPENDED = 'SUSPENDED';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Actif',
            self::SUSPENDED => 'Suspendu',
        };
    }
}
