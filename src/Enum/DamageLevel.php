<?php

declare(strict_types=1);

namespace App\Enum;

/** Gravité d'une dégradation, déclarée par le bibliothécaire au retour. */
enum DamageLevel: string
{
    case Minor = 'minor';
    case Major = 'major';

    public function label(): string
    {
        return match ($this) {
            self::Minor => 'Légère (20 MAD)',
            self::Major => 'Grave (50 MAD)',
        };
    }

    public function amountCents(): int
    {
        return match ($this) {
            self::Minor => 2000,
            self::Major => 5000,
        };
    }
}
