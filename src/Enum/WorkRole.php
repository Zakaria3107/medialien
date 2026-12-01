<?php

declare(strict_types=1);

namespace App\Enum;

enum WorkRole: string
{
    case Author = 'author';
    case Scriptwriter = 'scriptwriter';
    case Artist = 'artist';
    case Director = 'director';

    public function label(): string
    {
        return match ($this) {
            self::Author => 'Auteur',
            self::Scriptwriter => 'Scénariste',
            self::Artist => 'Dessinateur',
            self::Director => 'Réalisateur',
        };
    }
}
