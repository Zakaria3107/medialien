<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\InputBag;

/**
 * Lit un identifiant ou un numéro (> 0) dans la requête SANS jamais planter.
 *
 * Pourquoi : en Symfony 7, InputBag::getInt() lève une erreur HTTP 400 si la valeur n'est pas
 * un entier, y compris pour une chaîne vide. Or un formulaire envoie « site= » quand on garde
 * l'option « Les deux médiathèques » (anomalie relevée par Zakaria au checkpoint 3).
 * Ici : vide, texte, zéro ou négatif → null (le filtre est simplement ignoré).
 */
final class RequestNumber
{
    /** @param InputBag<string|int|float|bool> $bag */
    public static function positive(InputBag $bag, string $key): ?int
    {
        $value = $bag->get($key);
        if (\is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (\is_string($value) && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }

        return null;
    }
}
