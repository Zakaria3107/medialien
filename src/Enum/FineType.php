<?php

declare(strict_types=1);

namespace App\Enum;

enum FineType: string
{
    case Late = 'late';
    case Lost = 'lost';
    case Damaged = 'damaged';

    public function label(): string
    {
        return match ($this) {
            self::Late => 'Retard',
            self::Lost => 'Perte',
            self::Damaged => 'Dégradation',
        };
    }
}
