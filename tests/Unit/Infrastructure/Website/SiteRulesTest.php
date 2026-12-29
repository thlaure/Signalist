<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Website;

use App\Infrastructure\Website\SiteRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SiteRulesTest extends TestCase
{
    #[DataProvider('rules')]
    public function testItFollowsRobotsTxt(string $robots, string $path, bool $expected): void
    {
        $this->assertSame($expected, new SiteRules($robots)->allows('https://example.com'.$path));
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function rules(): iterable
    {
        yield 'nothing' => ['', '/a', true];

        yield 'everything' => ["User-agent: *\nDisallow: /", '/a', false];

        yield 'an empty rule allows' => ["User-agent: *\nDisallow:", '/a', true];

        yield 'another robot' => ["User-agent: Other\nDisallow: /", '/a', true];

        yield 'our name wins' => ["User-agent: *\nDisallow: /\n\nUser-agent: signalist # us\nDisallow: /private", '/a', true];

        yield 'a shared group' => ["User-agent: Other\nUser-agent: *\nDisallow: /a", '/a/b', false];

        yield 'the most precise rule' => ["User-agent: *\nDisallow: /blog\nAllow: /blog/public", '/blog/public/1', true];

        yield 'a wildcard' => ["User-agent: *\nDisallow: /*/feed/$", '/blog/feed/', false];

        yield 'an end' => ["User-agent: *\nDisallow: /*.pdf$", '/a.pdf?page=1', true];

        yield 'a query' => ["User-agent: *\nDisallow: /*?s=", '/?s=word', false];
    }

    public function testItSeesTheRefusalOfAiTools(): void
    {
        $this->assertTrue(new SiteRules("User-agent: *\nContent-Signal: search=yes, ai-input=no\nAllow: /")->refusesAi);
        $this->assertFalse(new SiteRules("User-agent: *\nContent-Signal: search=yes, ai-train=no\nAllow: /")->refusesAi, 'Nothing is trained here.');
        $rules = new SiteRules('', '[{"location": "/news/*", "tdm-reservation": 1}, {"location": "/", "tdm-reservation": 0}]');
        $this->assertSame([false, true], [$rules->allows('https://example.com/news/1'), $rules->allows('https://example.com/blog/1')]);
    }

    public function testAHostilePatternIsReadInLinearTime(): void
    {
        $rules = new SiteRules("User-agent: *\nDisallow: /".str_repeat('*a', 5000).'$');
        $start = hrtime(true);
        $this->assertTrue($rules->allows('https://example.com/'.str_repeat('a', 2000)));
        $this->assertLessThan(1, (hrtime(true) - $start) / 1e9);
    }
}
