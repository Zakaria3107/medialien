<?php

declare(strict_types=1);

namespace App\Enum;

enum CopyStatus: string
{
    case Available = 'available';
    case OnLoan = 'on_loan';
    case OnHold = 'on_hold';
    case InTransit = 'in_transit';
    case Lost = 'lost';
    case Damaged = 'damaged';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Disponible',
            self::OnLoan => 'Emprunté',
            self::OnHold => 'Mis de côté',
            self::InTransit => 'En transit',
            self::Lost => 'Perdu',
            self::Damaged => 'Abîmé',
            self::Withdrawn => 'Retiré',
        };
    }
}
