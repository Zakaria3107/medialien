<?php

declare(strict_types=1);

namespace App\Enum;

enum TransferReason: string
{
    case Reservation = 'reservation';
    case ReturnToHome = 'return_to_home';

    public function label(): string
    {
        return match ($this) {
            self::Reservation => 'Réservation',
            self::ReturnToHome => 'Retour au site d\'origine',
        };
    }
}
