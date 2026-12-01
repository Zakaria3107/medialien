<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Edition;
use App\Entity\Work;
use App\Enum\ImportStatus;
use App\OpenLibrary\BookData;

/** Résultat pour UN ISBN : aperçu, création, ou ligne d'un import par lot. */
final class ImportResult
{
    /**
     * @param array<string, array{label: string, local: string, remote: string}> $differences champ => valeurs (fiche existante)
     */
    public function __construct(
        public readonly string $input,
        public readonly ?string $isbn,
        public readonly ImportStatus $status,
        public readonly ?BookData $book = null,
        public readonly ?Edition $edition = null,
        public readonly ?Work $matchedWork = null,
        public readonly array $differences = [],
    ) {
    }

    public function message(): string
    {
        return match ($this->status) {
            ImportStatus::New => null !== $this->matchedWork
                ? sprintf('Nouvelle édition de l\'œuvre existante « %s ».', $this->matchedWork->getTitle())
                : 'Nouvelle œuvre et nouvelle édition.',
            ImportStatus::Incomplete => 'Champs manquants : '.implode(', ', $this->book?->missingFields() ?? []).'.',
            ImportStatus::Conflict => 'Différences : '.implode(', ', array_column($this->differences, 'label')).'. Rien n\'a été modifié.',
            default => $this->status->label(),
        };
    }
}
