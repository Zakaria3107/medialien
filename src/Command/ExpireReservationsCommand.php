<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\ReservationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * À lancer chaque jour (cron) : les réservations prêtes non retirées dans les 5 jours expirent,
 * et l'exemplaire passe au suivant de la file (ou retourne en rayon).
 */
#[AsCommand(name: 'app:reservations:expire', description: 'Expire les réservations prêtes non retirées à temps')]
final class ExpireReservationsCommand
{
    public function __construct(private readonly ReservationService $reservations)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $expired = $this->reservations->expireOverdue();
        foreach ($expired as $reservation) {
            $io->writeln(sprintf('- %s : réservation de %s (carte %s) expirée.',
                $reservation->getWork()->getTitle(),
                $reservation->getMember()->getFullName(),
                $reservation->getMember()->getCardNumber()));
        }
        $io->success(sprintf('%d réservation(s) expirée(s).', \count($expired)));

        return Command::SUCCESS;
    }
}
