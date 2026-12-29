<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Digest;

use App\Domain\Digest\Service\MailColors;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MailColorsTest extends TestCase
{
    #[DataProvider('brandColors')]
    public function testAnyBrandColorStaysReadable(string $color): void
    {
        $colors = MailColors::from($color);
        $this->assertSame($color, $colors['main']);
        $this->assertGreaterThanOrEqual(4.5, MailColors::contrast($colors['main'], $colors['onMain']));
        $this->assertGreaterThanOrEqual(4.5, MailColors::contrast($colors['link'], '#ffffff'));
        $this->assertGreaterThanOrEqual(4.5, MailColors::contrast($colors['link'], $colors['tint']));
    }

    /** @return iterable<string, array{string}> */
    public static function brandColors(): iterable
    {
        foreach (['#ffffff', '#000000', '#ffff00', '#4f46e5', '#ff8800', '#00ff00', '#777777', '#767676', '#ff0000', '#808080'] as $color) {
            yield $color => [$color];
        }
    }

    public function testAReadableColorIsLeftAlone(): void
    {
        $this->assertSame('#4f46e5', MailColors::from('#4f46e5')['link']);
    }
}
