<?php

declare(strict_types=1);

namespace App\Enum;

/** Résultat de l'import d'un ISBN (aperçu à l'unité ou ligne du récapitulatif par lot). */
enum ImportStatus: string
{
    case New = 'new';
    case Created = 'created';
    case Incomplete = 'incomplete';
    case Existing = 'existing';
    case Conflict = 'conflict';
    case NotFound = 'not_found';
    case Invalid = 'invalid';
    case Duplicate = 'duplicate';

    public function label(): string
    {
        return match ($this) {
            self::New => 'À créer',
            self::Created => 'Créé',
            self::Incomplete => 'Créé, à compléter',
            self::Existing => 'Déjà au catalogue (identique)',
            self::Conflict => 'Déjà au catalogue, données différentes',
            self::NotFound => 'Introuvable sur Open Library',
            self::Invalid => 'ISBN invalide',
            self::Duplicate => 'En double dans la liste',
        };
    }

    /** Classe Bootstrap pour l'affichage. */
    public function color(): string
    {
        return match ($this) {
            self::New, self::Created => 'success',
            self::Incomplete, self::Conflict => 'warning',
            self::Existing, self::Duplicate => 'secondary',
            self::NotFound, self::Invalid => 'danger',
        };
    }
}
