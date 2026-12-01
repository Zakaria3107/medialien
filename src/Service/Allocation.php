<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Reservation;
use App\Entity\Transfer;

/**
 * Ce qu'il faut faire d'un exemplaire qui vient de se libérer (retour, réception, expiration…).
 * Sert à afficher la consigne au guichet : « à mettre de côté pour X », « à envoyer à Y »…
 */
final class Allocation
{
    public const SHELVE = 'shelve';
    public const HOLD_FOR_RESERVATION = 'hold';
    public const SEND_FOR_RESERVATION = 'send_reservation';
    public const SEND_HOME = 'send_home';

    private function __construct(
        public readonly string $outcome,
        public readonly ?Reservation $reservation = null,
        public readonly ?Transfer $transfer = null,
    ) {
    }

    public static function shelve(): self
    {
        return new self(self::SHELVE);
    }

    public static function holdFor(Reservation $reservation): self
    {
        return new self(self::HOLD_FOR_RESERVATION, $reservation);
    }

    public static function sendFor(Reservation $reservation, Transfer $transfer): self
    {
        return new self(self::SEND_FOR_RESERVATION, $reservation, $transfer);
    }

    public static function sendHome(Transfer $transfer): self
    {
        return new self(self::SEND_HOME, null, $transfer);
    }

    /** Consigne lisible pour le bibliothécaire. */
    public function instruction(): string
    {
        return match ($this->outcome) {
            self::SHELVE => 'À remettre en rayon.',
            self::HOLD_FOR_RESERVATION => sprintf('À mettre de côté pour %s (carte %s) jusqu\'au %s.',
                $this->reservation?->getMember()->getFullName(),
                $this->reservation?->getMember()->getCardNumber(),
                $this->reservation?->getHoldUntil()?->format('d/m/Y')),
            self::SEND_FOR_RESERVATION => sprintf('À envoyer à %s : réservé par %s.',
                $this->transfer?->getToSite()->getName(),
                $this->reservation?->getMember()->getFullName()),
            self::SEND_HOME => sprintf('À renvoyer à son site d\'origine : %s.', $this->transfer?->getToSite()->getName()),
            default => '',
        };
    }
}
