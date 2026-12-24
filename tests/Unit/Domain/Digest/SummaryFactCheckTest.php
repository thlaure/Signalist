<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Digest;

use App\Domain\Digest\Service\SummaryFactCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SummaryFactCheckTest extends TestCase
{
    #[DataProvider('supported')]
    public function testAcceptsNumbersOfTheSource(string $source, string $summary): void
    {
        self::assertTrue(new SummaryFactCheck()->supports($source, $summary));
    }

    /** @return iterable<string, array{string, string}> */
    public static function supported(): iterable
    {
        yield 'no number' => ['Le train est en retard.', 'The train is late.'];

        yield 'thousands in both languages' => ['Amende de 15 000 euros', 'A fine of 15,000 euros.'];

        yield 'decimals in both languages' => ['La moyenne est de 13,5.', 'The average is 13.5.'];

        yield 'time and version' => ['Kassis 1.2.0 sort à 20:30', 'Kassis 1.2.0 sort à 20:30.'];

        yield 'price in dollars' => ['Friend passe à 999 dollars par mois', 'Friend coûte 999 $ par mois.'];

        yield 'number words' => ['Fifteen months later, after six-month roadmaps', 'Après 15 mois et des plans de 6 mois.'];

        yield 'french number words' => ['Dix-huit villes, quatre-vingts trams', '18 cities and 80 trams.'];

        yield 'french colon' => ['Trois villes', 'Trois villes : Rennes, Lyon et Nice.'];
    }

    /** Real mistakes of qwen3:4b, except the last one. */
    #[DataProvider('corrupted')]
    public function testRejectsCorruptedText(string $source, string $summary): void
    {
        self::assertFalse(new SummaryFactCheck()->supports($source, $summary));
    }

    /** @return iterable<string, array{string, string}> */
    public static function corrupted(): iterable
    {
        yield 'price' => ['from $16 to $20', 'Figma passe de $16 à $2.00.'];

        yield 'version' => ['PostgreSQL 19 is out', 'PostgreSQL 1.9 est sorti.'];

        yield 'split number' => ['moved its 14 designers, 1 by 1, in 4 weeks', 'It moved its 1:4 designers.'];

        yield 'year' => ['the 2024 bleaching', 'After the 2.024 bleaching.'];

        yield 'spaced year' => ['the 2024 bleaching', 'After the 2 024 bleaching.'];

        yield 'hole' => ['Épisode 88', 'Épisode . Bonne écoute !'];

        yield 'broken word' => ['Le sommeil', 'Un épisode sur le somme: une discussion.'];

        yield 'broken accent' => ['Noël', 'La fête de No:ël.'];

        yield 'part of a compound number word' => ['Twenty-five cities', 'Une liste de 20 villes.'];

        yield 'article read as a number' => ['Une ville ouvre un tram', 'Une ville ouvre 1 tram.'];

        yield 'invented number' => ['Les prix montent.', 'Les prix montent de 12 %.'];
    }
}
