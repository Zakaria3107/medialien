<?php

declare(strict_types=1);

namespace App\OpenLibrary;

/**
 * Ce qu'Open Library sait d'un ISBN, déjà nettoyé (chaînes vides → null, année extraite de la date).
 * Objet en lecture seule : on ne l'enregistre jamais tel quel, le service d'import décide quoi en faire.
 */
final class BookData
{
    /** @param list<string> $authors */
    public function __construct(
        public readonly string $isbn,
        public readonly ?string $title,
        public readonly array $authors,
        public readonly ?string $publisher,
        public readonly ?int $year,
        public readonly ?int $pageCount,
        public readonly ?string $coverUrl,
        public readonly ?string $sourceUrl = null,
    ) {
    }

    /**
     * Construit à partir de la réponse « jscmd=data » d'Open Library pour un ISBN.
     *
     * @param array<string, mixed> $data
     */
    public static function fromApi(string $isbn, array $data): self
    {
        $text = static fn (mixed $v): ?string => \is_string($v) && '' !== trim($v) ? trim($v) : null;

        $authors = [];
        foreach ((array) ($data['authors'] ?? []) as $author) {
            $name = $text($author['name'] ?? null);
            if (null !== $name) {
                $authors[] = $name;
            }
        }

        $year = null;
        if (\is_string($data['publish_date'] ?? null) && preg_match('/\b(1[4-9]\d{2}|20\d{2})\b/', $data['publish_date'], $m)) {
            $year = (int) $m[1];
        }

        $pages = $data['number_of_pages'] ?? null;

        return new self(
            isbn: $isbn,
            title: $text($data['title'] ?? null),
            authors: $authors,
            publisher: $text($data['publishers'][0]['name'] ?? null),
            year: $year,
            pageCount: \is_int($pages) && $pages > 0 ? $pages : null,
            coverUrl: $text($data['cover']['medium'] ?? null),
            sourceUrl: $text($data['url'] ?? null),
        );
    }

    /**
     * Champs utiles absents de la réponse (→ fiche marquée « à compléter », DECISIONS Q5).
     *
     * @return list<string>
     */
    public function missingFields(): array
    {
        return array_keys(array_filter([
            'titre' => null === $this->title,
            'auteur(s)' => [] === $this->authors,
            'éditeur' => null === $this->publisher,
            'année' => null === $this->year,
            'nombre de pages' => null === $this->pageCount,
        ]));
    }

    public function isComplete(): bool
    {
        return [] === $this->missingFields();
    }
}
