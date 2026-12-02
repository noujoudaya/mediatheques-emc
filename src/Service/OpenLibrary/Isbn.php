<?php

namespace App\Service\OpenLibrary;

/**
 * Validation locale d'un ISBN (somme de contrôle), avant tout appel réseau.
 * Un ISBN-10 valide est converti en ISBN-13 (préfixe 978), la forme stockée en base.
 */
final class Isbn
{
    /** Retourne l'ISBN-13 normalisé (chiffres uniquement), ou null si la saisie n'est pas un ISBN valide. */
    public static function toIsbn13(string $input): ?string
    {
        $isbn = strtoupper(preg_replace('/[\s-]+/', '', $input));

        if (preg_match('/^\d{9}[\dX]$/', $isbn)) {
            if (!self::isValidIsbn10($isbn)) {
                return null;
            }
            $core = '978'.substr($isbn, 0, 9);

            return $core.self::isbn13CheckDigit($core);
        }

        if (preg_match('/^97[89]\d{10}$/', $isbn)) {
            return self::isbn13CheckDigit(substr($isbn, 0, 12)) === $isbn[12] ? $isbn : null;
        }

        return null;
    }

    /** ISBN-10 : somme des chiffres pondérés de 10 à 1 divisible par 11 ; X vaut 10 (dernière position seulement). */
    private static function isValidIsbn10(string $isbn): bool
    {
        $sum = 0;
        for ($i = 0; $i < 10; ++$i) {
            $digit = 'X' === $isbn[$i] ? 10 : (int) $isbn[$i];
            $sum += $digit * (10 - $i);
        }

        return 0 === $sum % 11;
    }

    /** ISBN-13 : poids alternés 1 et 3 ; la clé complète la somme au multiple de 10 supérieur. */
    private static function isbn13CheckDigit(string $first12): string
    {
        $sum = 0;
        for ($i = 0; $i < 12; ++$i) {
            $sum += (int) $first12[$i] * (0 === $i % 2 ? 1 : 3);
        }

        return (string) ((10 - $sum % 10) % 10);
    }
}
