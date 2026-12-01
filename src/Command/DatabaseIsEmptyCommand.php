<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\SiteRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Utilisée par docker/entrypoint.sh : code 0 si la base n'a encore aucune donnée
 * (on peut charger les fixtures), code 1 sinon (on ne touche à rien).
 */
#[AsCommand(name: 'app:database:is-empty', description: 'Code de sortie 0 si la base ne contient aucune donnée métier')]
final class DatabaseIsEmptyCommand
{
    public function __construct(private readonly SiteRepository $sites)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $count = $this->sites->count([]);
        $io->writeln(0 === $count ? 'Base vide.' : sprintf('Base déjà peuplée (%d site(s)).', $count));

        return 0 === $count ? Command::SUCCESS : Command::FAILURE;
    }
}
