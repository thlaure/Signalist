<?php

declare(strict_types=1);

namespace App\Domain\Digest\Service;

use function in_array;
use function strlen;

/**
 * Small local models sometimes corrupt figures and words: "14" becomes "1:4", "2027" becomes "2.027",
 * "Episode 88" becomes "Episode ." and "sommeil" becomes "somme:". Such a summary must never reach a reader,
 * so every number and every colon glued to a word must exist in the source as well.
 * A number written in words in the source may become digits: "Fifteen months" gives "15 mois".
 */
final readonly class SummaryFactCheck
{
    private const string NUMBER = '/\d{1,3}(?:[ \x{A0}\x{202F}]\d{3})+(?!\d)|\d+(?:[.,]\d+)*/u';

    private const string THOUSANDS_SEPARATOR = '/[ \x{A0}\x{202F},](?=\d{3}(?!\d))/u';

    private const string HOLE = '/\s[.,](?!\d)|\.\.\s/u';

    private const string GLUED_COLON = '/[\p{L}\d]+:[\p{L}\d]*/u';

    /**
     * "un" and "une" are missing on purpose: as articles they would allow the digit 1 almost everywhere.
     * Compounds such as "twenty-five" are not read, and never count as 20 or 5.
     */
    private const array WORDS = [
        'one' => '1', 'two' => '2', 'three' => '3', 'four' => '4', 'five' => '5', 'six' => '6', 'seven' => '7',
        'eight' => '8', 'nine' => '9', 'ten' => '10', 'eleven' => '11', 'twelve' => '12', 'thirteen' => '13',
        'fourteen' => '14', 'fifteen' => '15', 'sixteen' => '16', 'seventeen' => '17', 'eighteen' => '18',
        'nineteen' => '19', 'twenty' => '20', 'thirty' => '30', 'forty' => '40', 'fifty' => '50', 'sixty' => '60',
        'seventy' => '70', 'eighty' => '80', 'ninety' => '90',
        'deux' => '2', 'trois' => '3', 'quatre' => '4', 'cinq' => '5', 'sept' => '7', 'huit' => '8', 'neuf' => '9',
        'dix' => '10', 'onze' => '11', 'douze' => '12', 'treize' => '13', 'quatorze' => '14', 'quinze' => '15',
        'seize' => '16', 'dix-sept' => '17', 'dix-huit' => '18', 'dix-neuf' => '19', 'vingt' => '20',
        'trente' => '30', 'quarante' => '40', 'cinquante' => '50', 'soixante' => '60', 'quatre-vingts' => '80',
    ];

    public function supports(string $source, string $summary): bool
    {
        $known = [...$this->numbers($source), ...$this->spelledNumbers($source)];
        preg_match_all(self::GLUED_COLON, $summary, $colons);

        return 1 !== preg_match(self::HOLE, $summary)
            && array_all($colons[0], static fn (string $word): bool => str_contains($source, $word))
            && array_all($this->numbers($summary), static fn (string $number): bool => in_array($number, $known, true));
    }

    /** @return list<string> French and English notations compare equal: "15 000" and "15,000", "13,5" and "13.5" */
    private function numbers(string $text): array
    {
        preg_match_all(self::NUMBER, $text, $matches);

        return array_map(
            static fn (string $number): string => str_replace(',', '.', preg_replace(self::THOUSANDS_SEPARATOR, '_', $number) ?? $number),
            $matches[0],
        );
    }

    /** @return list<string> */
    private function spelledNumbers(string $text): array
    {
        $words = array_keys(self::WORDS);
        usort($words, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $any = implode('|', $words);
        preg_match_all('/(?<![\p{L}-])(?:'.$any.')(?!\p{L}|-(?:'.$any.'|et|un))/u', mb_strtolower($text), $matches);

        return array_map(static fn (string $word): string => self::WORDS[$word], $matches[0]);
    }
}
