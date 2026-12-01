<?php

declare(strict_types=1);

namespace App\Command;

use App\OpenLibrary\OpenLibraryUnavailableException;
use App\Service\CatalogImportService;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Import par lot depuis un fichier (un ISBN par ligne, ou CSV avec l'ISBN en 1re colonne).
 * Même règles que l'écran : rien d'existant n'est modifié, récapitulatif ligne par ligne.
 */
#[AsCommand(name: 'app:catalog:import-isbn', description: 'Crée des fiches depuis une liste d\'ISBN (Open Library)')]
final class ImportIsbnCommand
{
    public function __construct(private readonly CatalogImportService $importer)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Fichier CSV ou texte : un ISBN par ligne (1re colonne)')] string $file): int
    {
        if (!is_file($file) || !is_readable($file)) {
            $io->error(sprintf('Fichier introuvable : %s', $file));

            return Command::INVALID;
        }
        $inputs = CatalogImportService::parseList((string) file_get_contents($file));
        if ([] === $inputs) {
            $io->warning('Aucun ISBN trouvé dans le fichier.');

            return Command::INVALID;
        }

        try {
            $results = $this->importer->importBatch($inputs);
        } catch (OpenLibraryUnavailableException $e) {
            $io->error($e->getMessage().' Aucune fiche n\'a été créée.');

            return Command::FAILURE;
        }

        $rows = [];
        $summary = [];
        foreach ($results as $r) {
            $rows[] = [$r->input, $r->isbn ?? '—', $r->status->label(), $r->edition?->getWork()->getTitle() ?? $r->book?->title ?? '', \in_array($r->status->value, ['incomplete', 'conflict', 'to_review'], true) ? $r->message() : ''];
            $summary[$r->status->label()] = ($summary[$r->status->label()] ?? 0) + 1;
        }
        $io->table(['Saisi', 'ISBN-13', 'Résultat', 'Titre', 'Détail'], $rows);
        $io->success(implode(' · ', array_map(static fn (string $k, int $v): string => "{$k} : {$v}", array_keys($summary), $summary)));

        return Command::SUCCESS;
    }
}
