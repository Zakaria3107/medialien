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
     * @param list<Work>                                                          $candidates  œuvres du même auteur au titre différent (traduction ?)
     */
    public function __construct(
        public readonly string $input,
        public readonly ?string $isbn,
        public readonly ImportStatus $status,
        public readonly ?BookData $book = null,
        public readonly ?Edition $edition = null,
        public readonly ?Work $matchedWork = null,
        public readonly array $differences = [],
        public readonly array $candidates = [],
    ) {
    }

    /** Le bibliothécaire doit choisir : rattacher à une œuvre existante ou en créer une nouvelle. */
    public function needsWorkChoice(): bool
    {
        return null === $this->matchedWork && [] !== $this->candidates
            && \in_array($this->status, [ImportStatus::New, ImportStatus::ToReview], true);
    }

    public function message(): string
    {
        if ($this->needsWorkChoice()) {
            return sprintf('Titre différent, mais %d œuvre(s) du même auteur au catalogue (%s) : traduction ou autre titre ? À rattacher ou à créer, au choix du bibliothécaire.',
                \count($this->candidates), implode(', ', array_map(static fn (Work $w): string => '« '.$w->getTitle().' »', $this->candidates)));
        }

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
