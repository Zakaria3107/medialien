<?php

declare(strict_types=1);

namespace App\Enum;

enum FineStatus: string
{
    case Unpaid = 'unpaid';
    case Paid = 'paid';
    case Waived = 'waived';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Impayée',
            self::Paid => 'Payée',
            self::Waived => 'Annulée',
        };
    }
}
