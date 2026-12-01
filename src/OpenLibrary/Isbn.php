<?php

declare(strict_types=1);

namespace App\OpenLibrary;

/**
 * Validation et normalisation des ISBN.
 * Accepte un ISBN-10 ou un ISBN-13, avec ou sans tirets/espaces, et renvoie toujours un ISBN-13
 * (13 chiffres) : c'est la forme stockée en base. Null si la clé de contrôle est fausse.
 */
final class Isbn
{
    public static function normalize(string $raw): ?string
    {
        $isbn = strtoupper((string) preg_replace('/[\s\-‐–—.]/u', '', trim($raw)));

        if (preg_match('/^\d{9}[\dX]$/', $isbn)) {
            return self::isValidIsbn10($isbn) ? self::isbn10To13($isbn) : null;
        }
        if (preg_match('/^97[89]\d{10}$/', $isbn)) {
            return self::checkDigit13(substr($isbn, 0, 12)) === $isbn[12] ? $isbn : null;
        }

        return null;
    }

    /** ISBN-10 : somme des chiffres pondérés de 10 à 1 divisible par 11 (« X » vaut 10). */
    private static function isValidIsbn10(string $isbn): bool
    {
        $sum = 0;
        for ($i = 0; $i < 10; ++$i) {
            $digit = 'X' === $isbn[$i] ? 10 : (int) $isbn[$i];
            if ('X' === $isbn[$i] && 9 !== $i) {
                return false; // « X » seulement en dernière position
            }
            $sum += $digit * (10 - $i);
        }

        return 0 === $sum % 11;
    }

    /** ISBN-10 → ISBN-13 : préfixe 978 + 9 premiers chiffres + nouvelle clé. */
    private static function isbn10To13(string $isbn10): string
    {
        $base = '978'.substr($isbn10, 0, 9);

        return $base.self::checkDigit13($base);
    }

    /** Clé ISBN-13 : chiffres pondérés 1, 3, 1, 3… ; clé = (10 − somme mod 10) mod 10. */
    private static function checkDigit13(string $first12): string
    {
        $sum = 0;
        foreach (str_split($first12) as $i => $digit) {
            $sum += (int) $digit * (0 === $i % 2 ? 1 : 3);
        }

        return (string) ((10 - $sum % 10) % 10);
    }
}
