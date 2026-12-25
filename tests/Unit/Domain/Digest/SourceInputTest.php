<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Digest;

use App\Domain\Digest\DTO\SourceInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SourceInputTest extends TestCase
{
    #[DataProvider('addresses')]
    public function testAddsTheSchemeOnlyToPlainSiteAddresses(string $input, string $expected): void
    {
        self::assertSame($expected, new SourceInput($input)->url);
    }

    /** @return iterable<string, array{string, string}> */
    public static function addresses(): iterable
    {
        yield 'domain' => [' exemple.com ', 'https://exemple.com'];

        yield 'path' => ['www.exemple.com/blog?a=1', 'https://www.exemple.com/blog?a=1'];

        yield 'accent' => ['café.fr', 'https://café.fr'];

        yield 'kept http' => ['http://exemple.com/rss', 'http://exemple.com/rss'];

        // Left as they are, so that validation refuses them.
        yield 'one word' => ['not-a-url', 'not-a-url'];

        yield 'other scheme' => ['file:///etc/passwd', 'file:///etc/passwd'];

        yield 'script' => ['javascript:alert(1)', 'javascript:alert(1)'];

        yield 'credentials' => ['user@exemple.com', 'user@exemple.com'];

        yield 'spaces' => ['exemple.com est bien', 'exemple.com est bien'];
    }
}
