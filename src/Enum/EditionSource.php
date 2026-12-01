<?php

declare(strict_types=1);

namespace App\Enum;

enum EditionSource: string
{
    case Manual = 'manual';
    case OpenLibrary = 'open_library';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Saisie manuelle',
            self::OpenLibrary => 'Open Library',
        };
    }
}
