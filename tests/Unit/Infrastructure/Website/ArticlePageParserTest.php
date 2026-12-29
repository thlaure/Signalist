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

    #[DataProvider('writtenDates')]
    public function testItReadsADateInPlainWordsNextToTheTitle(string $body, ?string $day, string $language = 'fr'): void
    {
        $page = '<html lang="'.$language.'"><title>Title</title><body>'.$body.'<p>'.str_repeat('More details about it. ', 40).'</p>';
        $article = new ArticlePageParser()->article($page, 'https://example.com/a');
        $this->assertNotNull($article);
        $this->assertSame($day, $article->publishedAt?->format('Y-m-d'));
    }

    /** @return iterable<string, array{0: string, 1: ?string, 2?: string}> */
    public static function writtenDates(): iterable
    {
        yield 'French' => ['<h1>Avis</h1><span>3 min</span><span>21 décembre 2026</span>', '2026-12-21'];

        yield 'short French' => ['<h1>Avis</h1>Mis en ligne le 1er févr. 2026', '2026-02-01'];

        yield 'numbers' => ['<h1>Avis</h1>Publié le : 14/12/2026', '2026-12-14'];

        yield 'numbers in English' => ['<h1>News</h1>Published 04/12/2026', null, 'en'];

        yield 'English' => ['<h1>News</h1>By Sam, December 22nd, 2026', '2026-12-22', 'en'];

        yield 'above the title' => ['<div>PUBLIÉ LE 29/12/2026</div><h1>Avis</h1>', '2026-12-29'];

        yield 'above the title, about something else' => ['<div>Réunion du 28/12/2026</div><h1>Avis</h1>', null];

        yield 'a change' => ['<h1>Avis</h1>Mis à jour le 22 décembre 2026', null];

        yield 'a change, then the publication' => ['<h1>Avis</h1>Vérifié le 22 décembre 2026. Publié le 2 décembre 2026', '2026-12-02'];

        yield 'far from the title' => ['<h1>Avis</h1><p>'.str_repeat('Un long texte. ', 20).'Le 21 décembre 2026, tout change.</p>', null];

        yield 'a day that does not exist' => ['<h1>Avis</h1>31 février 2026', null];

        yield 'a month that does not exist' => ['<h1>Avis</h1>12 personnes 2026', null];
    }

    public function testAnUndatedPageMustLookLikeAnArticle(): void
    {
        $parser = new ArticlePageParser();
        $long = '<title>Title</title><p>'.str_repeat('More details about it. ', 40).'</p>';
        $this->assertNotNull($parser->article($long, 'https://example.com/a'));
        $this->assertNull($parser->article('<title>Title</title>'.self::TEXT, 'https://example.com/a'), 'Too short.');
        $this->assertNotNull($parser->article('<title>Title</title><meta property="og:type" content="website"><meta name="og:type" content="article">'.self::TEXT, 'https://example.com/a'), 'The site says so.');
        $this->assertNull($parser->article('<meta property="og:type" content="category">'.$long, 'https://example.com/a'));
        $this->assertNull($parser->article('<meta property="og:type" content="category"><h1>AI</h1>21 December 2026'.$long, 'https://example.com/a'), 'The date of the first article of the list.');
    }

    public function testItReadsASiteThatUsesNoParagraph(): void
    {
        $page = '<title>Title</title><meta property="og:type" content="article"><div>What comes above the title is not the text, even when it is long enough.</div><h1>Title</h1>Publié le 14/12/2026<div><a href="#">Print</a></div>'
            .'<h5>The library opens on Sundays &amp; Mondays, for six months, and then all year long.</h5><div>It stays closed in August.<br>Everybody may come, with or without a card, from ten to six.</div>';
        $this->assertSame('<p>The library opens on Sundays &amp; Mondays, for six months, and then all year long.</p><p>Everybody may come, with or without a card, from ten to six.</p>', new ArticlePageParser()->article($page, 'https://example.com/a')?->content);
    }

    public function testItLeavesOutTheLinksOfTheMenus(): void
    {
        $page = '<nav><a href="/menu">Menu</a></nav><header><a class="x" href="/a?b=1&amp;c=2">A</a></header><!-- <a href="/old">Old</a> --><a name="top">Top</a><a href="b">B</a><footer><a href="/legal">Legal</a></footer>';
        $this->assertSame(['/a?b=1&c=2', 'b'], new ArticlePageParser()->links($page));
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

        yield 'open titles' => ['<h1></h1>'.str_repeat('<p>text that is long enough to count 1 1 1 ', 20_000).str_repeat('<h1>1 january ', 200_000)];

        yield 'names that look alike' => [str_repeat('<navigation>', 300_000)];

        yield 'unfinished tags' => [str_repeat('<meta ', 500_000)];

        yield 'deep data' => ['<script type="application/ld+json">'.str_repeat('[', 200_000)];

        yield 'open data' => [str_repeat('<script type="application/ld+json">', 100_000)];
    }
}
