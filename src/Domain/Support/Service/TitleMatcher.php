<?php

declare(strict_types=1);

namespace App\Domain\Support\Service;

use function count;

use Symfony\Component\String\Slugger\AsciiSlugger;

final class TitleMatcher
{
    /** Shorter words (the, les, une) are in every title. */
    private const int MIN_WORD = 4;

    /** How many words of the first title are in the second, whatever the accents and the plurals. */
    public static function score(string $wanted, string $title): int
    {
        $others = self::words($title);

        return count(array_filter(self::words($wanted), static fn (string $word): bool => array_any($others, static fn (string $other): bool => str_starts_with($word, $other) || str_starts_with($other, $word))));
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        $words = explode('-', new AsciiSlugger()->slug($text)->lower()->toString());

        return array_values(array_filter($words, static fn (string $word): bool => mb_strlen($word) >= self::MIN_WORD));
    }
}
