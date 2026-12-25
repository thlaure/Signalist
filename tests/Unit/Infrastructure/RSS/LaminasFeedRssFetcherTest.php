<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\RSS;

use App\Domain\Feed\Exception\NoFeedFoundException;
use App\Infrastructure\RSS\LaminasFeedRssFetcher;

use function count;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class LaminasFeedRssFetcherTest extends TestCase
{
    private const string RSS = '<rss version="2.0"><channel><title>Found feed</title><link>https://example.com</link><description>d</description>'
        .'<item><guid>1</guid><title>One</title><link>https://example.com/1</link><pubDate>Tue, 13 Oct 2026 10:00:00 +0200</pubDate></item></channel></rss>';

    public function testFetchesRssWithArticleMetadata(): void
    {
        $xml = <<<'XML'
            <rss version="2.0"><channel><title>QA RSS</title><link>https://example.com</link><description>QA feed</description>
            <item><guid>article-1</guid><title>RSS article</title><link>https://example.com/article</link>
            <description><![CDATA[<p>A useful article description with enough words for a summary.</p>]]></description>
            <pubDate>Tue, 13 Oct 2026 10:00:00 GMT</pubDate><author>qa@example.com (QA Author)</author></item>
            </channel></rss>
            XML;
        $client = new MockHttpClient(new MockResponse($xml));
        $result = new LaminasFeedRssFetcher($client)->fetch('https://93.184.216.34/feed');

        self::assertSame('QA RSS', $result->feedTitle);
        self::assertCount(1, $result->articles);
        self::assertSame('article-1', $result->articles[0]->guid);
        self::assertSame('https://example.com/article', $result->articles[0]->url);
        self::assertSame('A useful article description with enough words for a summary.', $result->articles[0]->summary);
        self::assertSame('2026-10-13', $result->articles[0]->publishedAt?->format('Y-m-d'));
    }

    public function testFetchesAtomWithAuthorAndContent(): void
    {
        $xml = <<<'XML'
            <feed xmlns="http://www.w3.org/2005/Atom"><id>urn:qa:feed</id><title>QA Atom</title><updated>2026-10-13T10:00:00Z</updated>
            <entry><id>urn:qa:article</id><title>Atom article</title><updated>2026-10-13T10:00:00Z</updated>
            <link href="https://example.com/atom"/><author><name>QA Author</name></author><content type="html">&lt;p&gt;Article content&lt;/p&gt;</content></entry></feed>
            XML;
        $result = new LaminasFeedRssFetcher(new MockHttpClient(new MockResponse($xml)))->fetch('https://93.184.216.34/feed');

        self::assertSame('QA Atom', $result->feedTitle);
        self::assertSame('QA Author', $result->articles[0]->author);
        self::assertSame('<p>Article content</p>', $result->articles[0]->content);
    }

    public function testRejectsUnsuccessfulHttpResponse(): void
    {
        $fetcher = new LaminasFeedRssFetcher(new MockHttpClient(new MockResponse('private upstream error', ['http_code' => 503])));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to fetch RSS feed.');
        $fetcher->fetch('https://93.184.216.34/feed');
    }

    public function testRejectsOversizedFeed(): void
    {
        $fetcher = new LaminasFeedRssFetcher(new MockHttpClient(new MockResponse(str_repeat('x', 4 * 1024 * 1024 + 1))));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to fetch RSS feed.');
        $fetcher->fetch('https://93.184.216.34/feed');
    }

    public function testRejectsMalformedFeed(): void
    {
        $fetcher = new LaminasFeedRssFetcher(new MockHttpClient(new MockResponse('not XML')));
        $this->expectException(RuntimeException::class);
        $fetcher->fetch('https://93.184.216.34/feed');
    }

    public function testFollowsTheFeedAnnouncedByAWebPage(): void
    {
        $page = '<html><head><title>Blog</title><link rel="stylesheet" href="/a.css"><link rel="alternate" hreflang="fr" href="/fr">'
            .'<link rel="Alternate" type="application/rss+xml; charset=utf-8" href="../feed.xml#top"><link rel="alternate" type="application/atom+xml" href="/comments"></head></html>';
        $requested = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$requested, $page): MockResponse {
            $requested[] = $url;

            return new MockResponse(1 === count($requested) ? $page : self::RSS);
        });
        $result = new LaminasFeedRssFetcher($client)->fetch('https://93.184.216.34/blog/posts/');

        self::assertSame(['https://93.184.216.34/blog/posts/', 'https://93.184.216.34/blog/feed.xml'], $requested);
        self::assertSame('https://93.184.216.34/blog/feed.xml', $result->discoveredUrl);
        self::assertSame('Found feed', $result->feedTitle);
    }

    public function testADirectFeedHasNoDiscoveredUrl(): void
    {
        self::assertNull(new LaminasFeedRssFetcher(new MockHttpClient(new MockResponse(self::RSS)))->fetch('https://93.184.216.34/feed')->discoveredUrl);
    }

    public function testDiscoveryStopsAfterOneHop(): void
    {
        $client = new MockHttpClient(static fn (): MockResponse => new MockResponse('<link rel="alternate" type="application/rss+xml" href="/next">'));

        try {
            new LaminasFeedRssFetcher($client)->fetch('https://93.184.216.34/');
            self::fail('A page must not lead to another page.');
        } catch (NoFeedFoundException) {
            self::assertSame(2, $client->getRequestsCount());
        }
    }

    #[DataProvider('unusablePages')]
    public function testUnusablePagesNeverCauseASecondRequest(string $page): void
    {
        $client = new MockHttpClient(new MockResponse($page));

        try {
            new LaminasFeedRssFetcher($client)->fetch('https://93.184.216.34/');
            self::fail('No feed should be found.');
        } catch (RuntimeException) {
            self::assertSame(1, $client->getRequestsCount());
        }
    }

    /** Each of these exhausted 256 MB or ran for minutes when parsed naively. */
    #[DataProvider('hostileContents')]
    public function testHostileContentIsReadInBoundedTimeAndMemory(string $content): void
    {
        $fetcher = new LaminasFeedRssFetcher(new MockHttpClient(new MockResponse($content)));
        memory_reset_peak_usage();
        $memory = memory_get_usage();
        $start = hrtime(true);

        try {
            self::assertLessThanOrEqual(200, count($fetcher->fetch('https://93.184.216.34/')->articles));
        } catch (RuntimeException $error) {
            self::assertNotSame('', $error->getMessage());
        }
        self::assertLessThan(10, (hrtime(true) - $start) / 1e9);
        self::assertLessThan(150 * 1024 * 1024, memory_get_peak_usage() - $memory);
    }

    /** @return iterable<string, array{string}> */
    public static function hostileContents(): iterable
    {
        $fonts = '';
        for ($i = 0; $i < 1500; ++$i) {
            $fonts .= '<font size='.$i.'><p>';
        }

        yield 'formatting elements' => [$fonts];

        yield 'nested blocks' => [str_repeat('<div>', 200_000)];

        yield 'unfinished tags' => [str_repeat('<link ', 100_000)];

        yield 'unfinished comments' => [str_repeat('<!-- ', 100_000)];

        yield 'entity bomb' => ['<!DOCTYPE rss [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;"><!ENTITY c "&b;&b;&b;&b;&b;&b;&b;&b;">]><rss version="2.0"><channel><title>&c;</title></channel></rss>'];

        yield 'deep feed' => ['<rss version="2.0"><channel>'.str_repeat('<a>', 100_000).str_repeat('</a>', 100_000).'</channel></rss>'];

        yield 'thousands of entries' => ['<rss version="2.0"><channel><title>t</title>'.str_repeat('<item><title>x</title><link>https://example.com/</link></item>', 20_000).'</channel></rss>'];
    }

    /** @return iterable<string, array{string}> */
    public static function unusablePages(): iterable
    {
        yield 'link in a comment' => ['<!-- <link rel="alternate" type="application/rss+xml" href="/old"> -->'];

        yield 'no link' => ['<html><head></head><body>Hello</body></html>'];

        yield 'empty page' => [''];

        yield 'local file' => ['<link rel="alternate" type="application/rss+xml" href="file:///etc/passwd">'];

        yield 'credentials' => ['<link rel="alternate" type="application/rss+xml" href="https://user:pass@93.184.216.34/feed">'];

        yield 'private address' => ['<link rel="alternate" type="application/rss+xml" href="http://127.0.0.1/feed">'];

        yield 'private address through base' => ['<base href="http://10.0.0.1/"><link rel="alternate" type="application/rss+xml" href="feed">'];
    }

    public function testStoresPublicationDatesInUtc(): void
    {
        $result = new LaminasFeedRssFetcher(new MockHttpClient(new MockResponse(self::RSS)))->fetch('https://93.184.216.34/feed');
        self::assertSame('2026-10-13 08:00', $result->articles[0]->publishedAt?->format('Y-m-d H:i'));
    }

    public function testRejectsPrivateNetworkBeforeTransport(): void
    {
        $client = new MockHttpClient(new MockResponse('unused'));

        try {
            new LaminasFeedRssFetcher($client)->fetch('http://127.0.0.1/feed');
            self::fail('Private network source must be rejected.');
        } catch (RuntimeException $error) {
            self::assertSame('Failed to fetch RSS feed.', $error->getMessage());
            self::assertSame(0, $client->getRequestsCount());
        }
    }
}
