<?php

declare(strict_types=1);

namespace App\Enum;

enum EditionRole: string
{
    case Translator = 'translator';
    case Illustrator = 'illustrator';
    case Prefacer = 'prefacer';

    public function label(): string
    {
        return match ($this) {
            self::Translator => 'Traducteur',
            self::Illustrator => 'Illustrateur',
            self::Prefacer => 'Préfacier',
        };
    }
}
