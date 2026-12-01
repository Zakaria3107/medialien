<?php

declare(strict_types=1);

namespace App\Controller\Admin;

/** Transforme un enum PHP en choix « libellé français => cas » pour les listes déroulantes EasyAdmin. */
final class EnumChoices
{
    /**
     * @param class-string<\BackedEnum> $enumClass
     *
     * @return array<string, \BackedEnum>
     */
    public static function of(string $enumClass): array
    {
        $choices = [];
        foreach ($enumClass::cases() as $case) {
            $label = method_exists($case, 'label') ? $case->label() : $case->name;
            $choices[$label] = $case;
        }

        return $choices;
    }
}
