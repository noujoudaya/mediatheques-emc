<?php

namespace App\Controller\Admin;

/** Couleur des badges de statut dans le back-office (vert = normal, orange = à suivre, rouge = problème). */
final class StatusBadge
{
    private const VARIANTS = [
        'AVAILABLE' => 'success', 'ON_LOAN' => 'primary', 'ON_HOLD' => 'info', 'IN_TRANSIT' => 'warning', 'LOST' => 'danger', 'DAMAGED' => 'danger',
        'WAITING' => 'warning', 'READY' => 'info', 'FULFILLED' => 'success', 'CANCELLED' => 'secondary', 'EXPIRED' => 'secondary',
        'RECEIVED' => 'success', 'COMPLETE' => 'success', 'TO_REVIEW' => 'warning', 'ACTIVE' => 'success', 'SUSPENDED' => 'danger',
        'LATE' => 'warning', 'RESERVATION' => 'info', 'REBALANCE' => 'secondary', 'BOOK' => 'light', 'COMIC' => 'light', 'DVD' => 'light',
    ];

    /** @return array<string, string> valeur de l'enum => variante de badge, format attendu par ChoiceField::renderAsBadges() */
    public static function selector(): array
    {
        return self::VARIANTS;
    }
}
