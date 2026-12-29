<?php

declare(strict_types=1);

namespace App\Domain\Digest\Service;

use function sprintf;

/** Any brand color must stay readable (WCAG AA, 4.5:1), as a background and as the color of the links. */
final readonly class MailColors
{
    private const float READABLE = 4.5;

    private const string DARK = '#000000';

    /** @return array{main: string, onMain: string, link: string, tint: string} */
    public static function from(string $color): array
    {
        $link = $color;
        $tint = self::mix($color, '#ffffff', 0.92);

        while (self::contrast($link, $tint) < self::READABLE) {
            $link = self::mix($link, '#000000', 0.1);
        }

        return [
            'main' => $color,
            'onMain' => self::contrast($color, '#ffffff') >= self::READABLE || self::contrast($color, '#ffffff') > self::contrast($color, self::DARK) ? '#ffffff' : self::DARK,
            'link' => $link,
            'tint' => $tint,
        ];
    }

    public static function contrast(string $one, string $other): float
    {
        $luminances = [self::luminance($one), self::luminance($other)];

        return (max($luminances) + 0.05) / (min($luminances) + 0.05);
    }

    private static function luminance(string $color): float
    {
        [$red, $green, $blue] = array_map(static function (int $channel): float {
            $value = $channel / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, self::channels($color));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }

    private static function mix(string $color, string $with, float $share): string
    {
        $other = self::channels($with);

        // Rounded down, so darkening always moves.
        return '#'.implode('', array_map(static fn (int $channel, int $target): string => sprintf('%02x', (int) floor($channel + ($target - $channel) * $share)), self::channels($color), $other));
    }

    /** @return array{int, int, int} */
    private static function channels(string $color): array
    {
        return [(int) hexdec(substr($color, 1, 2)), (int) hexdec(substr($color, 3, 2)), (int) hexdec(substr($color, 5, 2))];
    }
}
