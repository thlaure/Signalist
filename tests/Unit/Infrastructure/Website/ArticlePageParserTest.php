<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Website;

use App\Infrastructure\Website\ArticlePageParser;
use App\Infrastructure\Website\WebResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ArticlePageParserTest extends TestCase
{
    private const string TEXT = '<p>The town library opens on Sundays from March, for six months.</p>';

    public function testItKeepsTheTextOfTheArticleOnly(): void
    {
        $page = '<html><head><title>Library | Site</title><meta property="og:title" content="The library &amp; you"><meta name="description" content="In short.">'
            .'<meta property="article:published_time" content="2026-12-20T10:00:00+02:00"></head><body><nav><p>Menu entries that are long enough to count.</p></nav>'
            .'<article><script>let p = "<p>Some code that is long enough to count.</p>"</script><p class="a">Opening hours &lt;b&gt; change <a href="/x">from March</a> in the town.<p>'.str_repeat('More details about it. ', 20).'</article>'
            .'<footer><p>Legal words that are long enough to count.</p></footer></body></html>';
        $article = new ArticlePageParser()->article($page, 'https://example.com/a');

        $this->assertNotNull($article);
        $this->assertSame(['The library & you', 'In short.', '2026-12-20 08:00'], [$article->title, $article->summary, $article->publishedAt?->format('Y-m-d H:i')]);
        $this->assertStringStartsWith('<p>Opening hours &lt;b&gt; change from March in the town.</p><p>More details', (string) $article->content);
        foreach (['Menu', 'code', 'Legal'] as $noise) {
            $this->assertStringNotContainsString($noise, (string) $article->content);
        }
    }

    #[DataProvider('pages')]
    public function testItTellsArticlesFromOtherPages(string $head, string $body, ?string $day): void
    {
        $this->assertSame($day, new ArticlePageParser()->article('<title>Title</title>'.$head.'<body>'.$body.'</body>', 'https://example.com/a')?->publishedAt?->format('Y-m-d'));
    }

    /** @return iterable<string, array{string, string, ?string}> */
    public static function pages(): iterable
    {
        yield 'no date' => ['<meta property="og:type" content="article">', self::TEXT, null];

        yield 'data for search engines' => ['<script type="application/ld+json">{"@graph":[{"@type":"WebSite"},{"@type":["BlogPosting"],"datePublished":"2026-12-19"}]}</script>', self::TEXT, '2026-12-19'];

        yield 'data about a plain page' => ['<script type="application/ld+json">{"@type":"WebPage","datePublished":"2026-12-19"}</script>', self::TEXT, null];

        yield 'data about quoted articles' => ['<script type="application/ld+json">{"@type":"CollectionPage","hasPart":[{"@type":"Article","datePublished":"2026-12-19"}]}</script>', self::TEXT, null];

        yield 'a visible date' => ['', '<article><time datetime="2026-12-18">18 Dec</time>'.self::TEXT.'</article>', '2026-12-18'];

        yield 'a page that is something else' => ['<meta property="og:type" content="website">', '<time datetime="2026-12-18">18 Dec</time>'.self::TEXT, null];

        yield 'a list of articles' => ['', str_repeat('<article><time datetime="2026-12-18">18 Dec</time>'.self::TEXT.'</article>', 2), null];

        yield 'a date to come' => ['<meta property="article:published_time" content="2126-12-18">', self::TEXT, null];

        yield 'nothing to read' => ['<meta property="article:published_time" content="2026-12-18">', '<p>Short</p>', null];
    }

    /** @param array<string, list<string>> $headers */
    #[DataProvider('refusals')]
    public function testItSeesTheRefusalOfAPage(string $html, array $headers, bool $expected): void
    {
        $this->assertSame($expected, new ArticlePageParser()->refuses(new WebResponse($html, 'https://example.com/a', $headers)));
    }

    /** @return iterable<string, array{string, array<string, list<string>>, bool}> */
    public static function refusals(): iterable
    {
        yield 'none' => ['<meta name="robots" content="index, follow">', [], false];

        yield 'rights reserved' => ['<meta name="tdm-reservation" content="1">', [], true];

        yield 'rights reserved by a header' => ['', ['tdm-reservation' => ['1']], true];

        yield 'no AI' => ['<meta name="robots" content="noai, noimageai">', [], true];

        yield 'no AI answers, by a header' => ['', ['content-signal' => ['search=yes, ai-input=no']], true];
    }

    #[DataProvider('hostilePages')]
    public function testAHostilePageIsReadInBoundedTimeAndMemory(string $page): void
    {
        memory_reset_peak_usage();
        $memory = memory_get_usage();
        $start = hrtime(true);
        new ArticlePageParser()->article('<title>T</title><meta name="date" content="2026-12-18">'.$page, 'https://example.com/a');
        $this->assertLessThan(5, (hrtime(true) - $start) / 1e9);
        $this->assertLessThan(200 * 1024 * 1024, memory_get_peak_usage() - $memory);
    }

    /** @return iterable<string, array{string}> */
    public static function hostilePages(): iterable
    {
        yield 'open paragraphs' => [str_repeat('<p>', 1_000_000)];

        yield 'many different paragraphs' => [implode('', array_map(static fn (int $i): string => '<p>'.$i.' some text that is long enough', range(1, 100_000)))];

        yield 'open articles' => [str_repeat('<article>', 300_000)];

        yield 'open navigation' => [str_repeat('<nav></nav>', 300_000)];

        yield 'names that look alike' => [str_repeat('<navigation>', 300_000)];

        yield 'unfinished tags' => [str_repeat('<meta ', 500_000)];

        yield 'deep data' => ['<script type="application/ld+json">'.str_repeat('[', 200_000)];

        yield 'open data' => [str_repeat('<script type="application/ld+json">', 100_000)];
    }
}
