<?php

declare(strict_types=1);

namespace App\Enum;

enum WorkType: string
{
    case Book = 'book';
    case Comic = 'comic';
    case Dvd = 'dvd';

    public function label(): string
    {
        return match ($this) {
            self::Book => 'Livre',
            self::Comic => 'Bande dessinée',
            self::Dvd => 'DVD',
        };
    }
}
