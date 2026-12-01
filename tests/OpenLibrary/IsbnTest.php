<?php

declare(strict_types=1);

namespace App\Tests\OpenLibrary;

use App\OpenLibrary\Isbn;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Validation / normalisation ISBN-10 et ISBN-13 (test unitaire pur, sans base). */
final class IsbnTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function valid(): iterable
    {
        yield 'ISBN-13 brut (L\'Étranger, Folio)' => ['9782070360024', '9782070360024'];
        yield 'ISBN-13 avec tirets' => ['978-2-07-036002-4', '9782070360024'];
        yield 'ISBN-13 avec espaces' => [' 978 2 07 036002 4 ', '9782070360024'];
        yield 'ISBN-10 converti en 13' => ['2070360024', '9782070360024'];
        yield 'ISBN-10 avec tirets' => ['2-07-036002-4', '9782070360024'];
        yield 'ISBN-10 terminé par X' => ['080442957X', '9780804429573'];
        yield 'ISBN-10 terminé par x minuscule' => ['080442957x', '9780804429573'];
        // Clé calculée à la main : 9+21+9+3+0+27+9+0+0+0+0+3 = 81 → (10 − 1) mod 10 = 9.
        yield 'préfixe 979' => ['9791099000019', '9791099000019'];
    }

    #[DataProvider('valid')]
    public function testValidIsbnIsNormalizedTo13Digits(string $raw, string $expected): void
    {
        self::assertSame($expected, Isbn::normalize($raw));
    }

    /** @return iterable<string, array{string}> */
    public static function invalid(): iterable
    {
        yield 'clé ISBN-13 fausse' => ['9782070360025'];
        yield 'clé ISBN-10 fausse' => ['2070360025'];
        yield 'X au milieu' => ['20703X0024'];
        yield 'trop court' => ['97820703600'];
        yield 'lettres' => ['ISBN-abc'];
        yield 'vide' => [''];
        yield '13 chiffres sans préfixe 978/979' => ['1234567890128'];
    }

    #[DataProvider('invalid')]
    public function testInvalidIsbnIsRejected(string $raw): void
    {
        self::assertNull(Isbn::normalize($raw));
    }
}
