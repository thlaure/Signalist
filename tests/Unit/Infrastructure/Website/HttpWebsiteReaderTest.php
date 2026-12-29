<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Website;

use App\Domain\Feed\DTO\WebsitePage;
use App\Domain\Feed\Exception\NoFeedFoundException;
use App\Domain\Feed\Exception\WebsiteRefusesException;
use App\Infrastructure\Website\HttpWebsiteReader;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function strlen;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class HttpWebsiteReaderTest extends TestCase
{
    private const string SITE = 'https://93.184.216.34';

    /** @var array<string, string|MockResponse> by path */
    private array $answers = ['/' => '<html lang="en"><title>Home</title></html>', '/blog' => '<html lang="en"><title>Blog</title></html>'];

    private MockHttpClient $http;

    public function testItListsTheSectionAskedForNewestFirst(): void
    {
        $this->answers['/sitemap.xml'] = $this->sitemap(['/blog/old' => '2026-12-01', '/about' => '2026-12-20', '/blog/new' => '2026-12-10T10:00:00Z', '/blog/undated' => null, 'https://other.example/blog/x' => '2026-12-11', '/blog' => '2026-12-12']);
        $site = $this->reader()->open(self::SITE.'/blog');
        $this->assertSame('Blog', $site->title);
        $this->assertSame(['/blog/new', '/blog/old'], $this->paths($site->pages));
    }

    public function testItFollowsAListOfListsAndReadsOnlyAFewOfThem(): void
    {
        $this->answers['/robots.txt'] = "User-agent: *\nDisallow: /blog/secret\nSitemap: ".self::SITE.'/all.xml';
        $lists = '';
        foreach (range(1, 40) as $number) {
            $lists .= '<sitemap><loc>'.self::SITE.'/tags-'.$number.'.xml</loc></sitemap>';
        }
        $this->answers['/all.xml'] = '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$lists.'<sitemap><loc>'.self::SITE.'/post-sitemap.xml.gz</loc></sitemap></sitemapindex>';
        $this->answers['/post-sitemap.xml.gz'] = (string) gzencode($this->sitemap(['/blog/a' => '2026-12-01', '/blog/secret' => '2026-12-02']));
        $this->assertSame(['/blog/a'], $this->paths($this->reader()->open(self::SITE.'/')->pages));
        $this->assertSame(9, $this->http->getRequestsCount(), 'The rules, the page and six lists.');
    }

    public function testItKeepsOneLanguage(): void
    {
        $this->answers['/sitemap.xml'] = $this->sitemap(['/es/blog/hello' => '2026-12-01', '/en-gb/blog/hello' => '2026-12-01', '/es/jobs/chef' => '2026-12-02']);
        $this->assertSame(['/en-gb/blog/hello'], $this->paths($this->reader()->open(self::SITE.'/blog')->pages));
        $this->assertEqualsCanonicalizing(['/en-gb/blog/hello', '/es/jobs/chef'], $this->paths($this->reader()->open(self::SITE.'/')->pages), 'What exists in one language only is kept.');
    }

    public function testItUsesTheDateOfTheNewsAndIgnoresImages(): void
    {
        $this->answers['/sitemap.xml'] = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"><url><image:image><image:loc>https://cdn.example/a.png</image:loc></image:image><loc>'.self::SITE.'/a</loc><lastmod>2026-12-20</lastmod><news:news><news:publication_date>2026-12-05</news:publication_date></news:news></url></urlset>';
        $pages = $this->reader()->open(self::SITE.'/')->pages;
        $this->assertSame(['/a'], $this->paths($pages));
        $this->assertSame('2026-12-05', $pages[0]->changedAt?->format('Y-m-d'));
    }

    public function testPagesOfAnotherSectionAreNotTheOnesAskedFor(): void
    {
        $this->answers['/sitemap.xml'] = $this->sitemap(['/jobs/chef' => '2026-12-02', '/blog/tags/ai' => '2026-12-02']);
        $this->expectException(NoFeedFoundException::class);
        $this->reader()->open(self::SITE.'/blog');
    }

    public function testItListsTheLinksOfTheSection(): void
    {
        $this->answers['/robots.txt'] = "User-agent: *\nDisallow: /blog/secret";
        $this->answers['/blog'] = $this->page(['/blog/short', '/blog/one-two-three#top', 'blog/one-two-three', '/blog', '/blog/', '/blog/tag/one-two-three', '/blog/page/2', '/blog/a-long-file.pdf', '/blog/secret', '/jobs/one-two-three', 'https://other.example/blog/one-two-three', 'mailto:a@example.com', 'javascript:void(0)', '//[', self::SITE.'/blog/plain']);
        $site = $this->reader()->links(self::SITE.'/blog');
        $this->assertSame('Blog', $site->title);
        $this->assertSame(['/blog/one-two-three', '/blog/short', '/blog/plain'], $this->paths($site->pages), 'Addresses that look like titles come first.');
        $this->assertNull($site->pages[0]->changedAt);
    }

    public function testWithoutASectionItListsTheAddressesThatLookLikeTitles(): void
    {
        $links = ['/about', '/our-team', '/2026/hello', '/p_4641632/fr/x', '/news/one-two-three', '/contact/one-two-three'];
        $this->answers['/blog'] = $this->answers['/'] = $this->page($links);
        $this->assertSame(['/2026/hello', '/p_4641632/fr/x', '/news/one-two-three'], $this->paths($this->reader()->links(self::SITE.'/')->pages));
        $this->assertCount(3, $this->reader()->links(self::SITE.'/blog')->pages);
    }

    public function testAPageBuiltByJavaScriptHasNoLink(): void
    {
        $this->expectException(NoFeedFoundException::class);
        $this->reader()->links(self::SITE.'/blog');
    }

    public function testItAsksForLikelyFeedsThatTheSiteAllows(): void
    {
        $this->answers['/robots.txt'] = "User-agent: *\nDisallow: /feed";
        $feeds = $this->reader()->likelyFeeds(self::SITE.'/blog');
        $this->assertSame(self::SITE.'/blog/feed', $feeds[0]);
        $this->assertContains(self::SITE.'/rss.xml', $feeds);
        $this->assertNotContains(self::SITE.'/feed', $feeds);

        $this->answers['/robots.txt'] = "User-agent: *\nContent-Signal: ai-input=no";
        $this->assertSame([], $this->reader()->likelyFeeds(self::SITE.'/blog'));
    }

    public function testItRespectsARefusal(): void
    {
        foreach (["User-agent: *\nDisallow: /", "User-agent: *\nContent-Signal: ai-input=no"] as $robots) {
            $this->answers['/robots.txt'] = $robots;

            foreach (['open', 'links'] as $list) {
                try {
                    $this->reader()->{$list}(self::SITE.'/');
                    $this->fail('The site refuses.');
                } catch (WebsiteRefusesException) {
                    $this->assertSame(2, $this->http->getRequestsCount(), 'Only the rules are read.');
                }
            }
        }
    }

    public function testRulesThatCannotBeReadAllowNothing(): void
    {
        $this->answers['/robots.txt'] = new MockResponse('', ['http_code' => 503]);
        $this->expectException(RuntimeException::class);
        $this->reader()->open(self::SITE.'/');
    }

    public function testASiteWithoutAListHasNothingToFollow(): void
    {
        $this->expectException(NoFeedFoundException::class);
        $this->reader()->open(self::SITE.'/');
    }

    public function testAListThatHidesEntitiesIsNotRead(): void
    {
        $this->answers['/sitemap.xml'] = '<!DOCTYPE urlset [<!ENTITY a SYSTEM "file:///etc/passwd">]>'.$this->sitemap(['/a' => '2026-12-01']);
        $this->expectException(NoFeedFoundException::class);
        $this->reader()->open(self::SITE.'/');
    }

    public function testASmallListThatHidesAHugeOneIsNotRead(): void
    {
        $this->answers['/sitemap.xml'] = (string) gzencode($this->sitemap(['/a' => '2026-12-01']).str_repeat(' ', 50 * 1024 * 1024));
        $this->expectException(NoFeedFoundException::class);
        $this->reader()->open(self::SITE.'/');
    }

    public function testItReadsAnArticleInAnOldEncoding(): void
    {
        $page = '<html><head><meta charset="iso-8859-1"><title>L’été</title><meta property="article:published_time" content="2026-12-18"></head><p>La bibliothèque ouvre le dimanche après-midi.</p>';
        $this->answers['/a'] = mb_convert_encoding(str_replace('’', "'", $page), 'ISO-8859-1', 'UTF-8');
        $article = $this->reader()->article(self::SITE.'/a');
        $this->assertSame(["L'été", '<p>La bibliothèque ouvre le dimanche après-midi.</p>'], [$article?->title, $article?->content]);
    }

    private function reader(): HttpWebsiteReader
    {
        $this->http = new MockHttpClient(function (string $method, string $url): MockResponse {
            $answer = $this->answers[substr($url, strlen(self::SITE))] ?? new MockResponse('', ['http_code' => 404]);

            return $answer instanceof MockResponse ? $answer : new MockResponse($answer);
        });

        return new HttpWebsiteReader($this->http);
    }

    /** @param list<string> $links */
    private function page(array $links): string
    {
        return '<html lang="en"><title>Blog</title>'.implode('', array_map(static fn (string $link): string => '<a href="'.$link.'">Read</a>', $links)).'</html>';
    }

    /** @param array<string, ?string> $pages the day of each */
    private function sitemap(array $pages): string
    {
        $xml = '';
        foreach ($pages as $path => $day) {
            $xml .= '<url><loc>'.(str_starts_with($path, '/') ? self::SITE : '').$path.'</loc>'.(null === $day ? '' : '<lastmod>'.$day.'</lastmod>').'</url>';
        }

        return '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$xml.'</urlset>';
    }

    /**
     * @param list<WebsitePage> $pages
     *
     * @return list<string>
     */
    private function paths(array $pages): array
    {
        return array_map(static fn (WebsitePage $page): string => substr($page->url, strlen(self::SITE)), $pages);
    }
}
