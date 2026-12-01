<?php

declare(strict_types=1);

namespace App\Enum;

enum TransferStatus: string
{
    case InTransit = 'in_transit';
    case Received = 'received';

    public function label(): string
    {
        return match ($this) {
            self::InTransit => 'En transit',
            self::Received => 'Reçu',
        };
    }
}
