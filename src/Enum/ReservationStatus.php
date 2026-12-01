<?php

declare(strict_types=1);

namespace App\Enum;

enum ReservationStatus: string
{
    case Waiting = 'waiting';
    case Ready = 'ready';
    case Fulfilled = 'fulfilled';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'En attente',
            self::Ready => 'Prête',
            self::Fulfilled => 'Honorée',
            self::Cancelled => 'Annulée',
            self::Expired => 'Expirée',
        };
    }
}
