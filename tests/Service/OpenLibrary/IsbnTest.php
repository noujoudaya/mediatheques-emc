<?php

namespace App\Tests\Service\OpenLibrary;

use App\Service\OpenLibrary\Isbn;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IsbnTest extends TestCase
{
    #[DataProvider('validIsbns')]
    public function testUnIsbnValideEstNormaliseEnIsbn13(string $input, string $expected): void
    {
        self::assertSame($expected, Isbn::toIsbn13($input));
    }

    /** @return iterable<string, array{string, string}> */
    public static function validIsbns(): iterable
    {
        yield 'ISBN-13 (L\'Étranger, Folio)' => ['9782070360024', '9782070360024'];
        yield 'ISBN-13 avec tirets et espaces' => ['978-2-07-036002-4 ', '9782070360024'];
        yield 'ISBN-10 converti en 978' => ['2070360024', '9782070360024'];
        yield 'ISBN-10 avec clé X' => ['0-8044-2957-X', '9780804429573'];
    }

    #[DataProvider('invalidIsbns')]
    public function testUnIsbnInvalideEstRefuseSansAppelReseau(string $input): void
    {
        self::assertNull(Isbn::toIsbn13($input));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidIsbns(): iterable
    {
        yield 'clé ISBN-13 fausse' => ['9782070360025'];
        yield 'clé ISBN-10 fausse' => ['2070360025'];
        yield 'X hors dernière position' => ['20703600X4'];
        yield 'mauvais préfixe' => ['9772070360024'];
        yield 'trop court' => ['12345'];
        yield 'lettres' => ['abcdefghij'];
    }
}
