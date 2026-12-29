<?php

declare(strict_types=1);

namespace App\Tests\Integration\Feed;

use App\Domain\Billing\Service\UsageBudget;
use App\Domain\Digest\Handler\SourceHandler;
use App\Domain\Digest\Service\SourcePolicy;
use App\Domain\Feed\Message\CrawlFeedMessage;
use App\Domain\Feed\MessageHandler\CrawlFeedMessageHandler;
use App\Domain\Feed\Port\FeedRepositoryInterface;
use App\Domain\Feed\Service\WebsiteCrawler;
use App\Entity\Article;
use App\Entity\Category;
use App\Entity\Feed;
use App\Entity\User;
use App\Infrastructure\Async\JobLock;
use App\Infrastructure\RSS\LaminasFeedRssFetcher;
use App\Infrastructure\Website\HttpWebsiteReader;
use App\Tests\Integration\DatabaseTestCase;

use const DATE_ATOM;
use const DATE_RSS;

use DateTimeImmutable;
use Psr\Log\NullLogger;

use function strlen;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CrawlDiscoveryTest extends DatabaseTestCase
{
    private const string SITE = 'https://93.184.216.34';

    private const string FEED = 'https://93.184.216.34/feed.xml';

    private MockHttpClient $http;

    private User $owner;

    private Category $category;

    private int $items = 1;

    /** Entries numbered above this one were published 31 days ago or more. */
    private int $recent = 100;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = new User()->setEmail('crawl@example.test')->setPassword('hash');
        $this->category = new Category()->setOwner($this->owner)->setName('Sources')->setSlug('sources');
        $this->entityManager->persist($this->owner);
        $this->entityManager->persist($this->category);
        $this->http = new MockHttpClient(fn (string $method, string $url): MockResponse => new MockResponse(self::FEED === $url
            ? $this->rss()
            : '<html><head><link rel="alternate" type="application/rss+xml" href="/feed.xml"></head></html>'));
    }

    public function testASiteAddressBecomesItsFeed(): void
    {
        $source = $this->source(self::SITE);
        $this->crawl($source);
        $this->assertSame([self::FEED, 'Example blog', 'active', null], [$source->getUrl(), $source->getTitle(), $source->getStatus(), $source->getLastError()]);
        $this->assertNotNull($source->getLastFetchedAt());
        $this->assertSame(1, $this->entityManager->getRepository(Article::class)->count([]));

        $this->crawl($source);
        $this->assertSame(3, $this->http->getRequestsCount(), 'The next crawl reads the feed directly.');
    }

    public function testAKnownFeedIsNotDuplicatedNorCrawledAgain(): void
    {
        $this->source(self::FEED);
        $source = $this->source(self::SITE);
        $this->crawl($source);
        $this->entityManager->refresh($source);
        $this->assertSame([self::SITE, 'paused'], [$source->getUrl(), $source->getStatus()]);
        $this->assertSame('The feed of this site is already in your sources.', $source->getLastError());
        $this->assertSame('duplicate', SourceHandler::output($source)['errorCode']);
        $this->assertSame(0, $this->entityManager->getRepository(Article::class)->count([]));

        $this->crawl($source);
        $this->assertSame(2, $this->http->getRequestsCount(), 'A duplicate is not read again.');
        $this->assertCount(1, self::getContainer()->get(SourcePolicy::class)->active($this->owner));
    }

    public function testAnotherUserMayFollowTheSameFeed(): void
    {
        $other = new User()->setEmail('other@example.test')->setPassword('hash');
        $category = new Category()->setOwner($other)->setName('Sources')->setSlug('sources');
        $this->entityManager->persist($other);
        $this->entityManager->persist($category);
        $this->entityManager->persist(new Feed()->setOwner($other)->setCategory($category)->setUrl(self::FEED)->setTitle('Theirs'));
        $source = $this->source(self::SITE);
        $this->crawl($source);
        $this->assertSame([self::FEED, 'active'], [$source->getUrl(), $source->getStatus()]);
    }

    public function testAPageWithoutFeedGetsAPlainMessage(): void
    {
        $this->http = $this->site([]);
        $source = $this->source(self::SITE);
        $this->crawl($source);
        $this->assertSame(['error', 'No article could be found at this address.'], [$source->getStatus(), $source->getLastError()]);
        $this->assertSame('no_feed', SourceHandler::output($source)['errorCode']);
        $this->assertNotNull($source->getLastFetchedAt());
    }

    public function testOneCrawlCannotUseTheWholeDailyBudgetInMvpMode(): void
    {
        $this->items = 40;
        $source = $this->source(self::FEED);
        $this->crawl($source);
        $articles = $this->entityManager->getRepository(Article::class)->findBy([], ['publishedAt' => 'DESC']);
        $this->assertCount(5, $articles);
        $this->assertSame('40', $articles[0]->getGuid(), 'The newest entries come first.');
    }

    public function testOldEntriesAreIgnoredWithoutUsingTheDailyBudget(): void
    {
        $this->items = 6;
        $this->recent = 2;
        $this->crawl($this->source(self::FEED));
        $articles = $this->entityManager->getRepository(Article::class)->findAll();
        $this->assertEqualsCanonicalizing(['1', '2'], array_map(static fn (Article $article): string => $article->getGuid(), $articles));
        $used = $this->entityManager->getConnection()->fetchOne('SELECT COALESCE(SUM(used), 0) FROM usage_counter');
        $this->assertSame(2, is_numeric($used) ? (int) $used : null);
    }

    public function testAnUnreachableSourceIsToldApartAndRecovers(): void
    {
        $feed = $this->http;
        $this->http = new MockHttpClient(new MockResponse('', ['http_code' => 503]));
        $source = $this->source(self::FEED);
        $this->crawl($source);
        $this->assertSame(['error', 'unreachable'], [$source->getStatus(), SourceHandler::output($source)['errorCode']]);

        $this->http = $feed;
        $this->crawl($source);
        $this->assertSame(['active', null], [$source->getStatus(), SourceHandler::output($source)['errorCode']]);
    }

    public function testAFeedThatNoPageAnnouncesIsFound(): void
    {
        $this->http = $this->site(['/rss.xml' => $this->rss()]);
        $source = $this->source(self::SITE);
        $this->crawl($source);
        $this->assertSame([self::SITE.'/rss.xml', 'Example blog', false], [$source->getUrl(), $source->getTitle(), $source->isReadFromPages()]);
    }

    public function testASiteWithoutFeedIsFollowedFromThePagesItLists(): void
    {
        $pages = ['/about' => '<title>About us</title><p>We are a team of people who write.</p>', '/new' => $this->article('New', '-1 day'), '/old' => $this->article('Old', '-60 days')];
        $this->http = $this->site($pages);
        $source = $this->source(self::SITE);
        $this->crawl($source);
        $this->assertSame([self::SITE, 'My site', 'active', true], [$source->getUrl(), $source->getTitle(), $source->getStatus(), $source->isReadFromPages()]);
        $this->assertSame(['New'], $this->titles());
        $listed = self::getContainer()->get(SourceHandler::class)->list($this->owner)['items'];
        $this->assertIsArray($listed);
        $this->assertSame([[['title' => 'New', 'url' => self::SITE.'/new']]], array_column($listed, 'latest'));

        $this->http = $this->site([...$pages, '/newer' => $this->article('Newer', '-1 hour')]);
        $this->crawl($source);
        $this->assertEqualsCanonicalizing(['New', 'Newer'], $this->titles());
        $this->assertSame(5, $this->http->getRequestsCount(), 'The rules, the page, the list and the new article.');
    }

    public function testASiteThatPublishesNoArticleIsRefusedAndOneThatForbidsItToo(): void
    {
        $source = $this->source(self::SITE);
        $this->http = $this->site(['/about' => '<title>About us</title><p>We are a team of people who write.</p>']);
        $this->crawl($source);
        $this->assertSame(['error', 'no_feed'], [$source->getStatus(), $source->getErrorCode()]);

        $this->http = $this->site(['/new' => $this->article('New', '-1 day'), '/robots.txt' => "User-agent: *\nDisallow: /"]);
        $this->crawl($source);
        $this->assertSame(['error', 'refused'], [$source->getStatus(), $source->getErrorCode()]);
        $this->assertSame([], $this->titles());
    }

    public function testASiteWithoutAListIsFollowedFromTheLinksOfItsPage(): void
    {
        $first = ['/blog/new' => $this->article('New', '-1 day'), '/blog/old' => $this->article('Old', '-60 days'), '/blog/undated' => $this->undated('Undated')];
        $source = $this->source(self::SITE.'/blog');
        $this->http = $this->linked($first);
        $this->crawl($source);
        $this->assertSame(['active', 'My blog', true], [$source->getStatus(), $source->getTitle(), $source->isReadFromLinks()]);
        $this->assertSame(['New'], $this->titles(), 'What was there before and has no date may be old.');

        $this->http = $this->linked($first);
        $this->crawl($source);
        $this->assertSame(3, $this->http->getRequestsCount(), 'Two files of rules and the page: nothing is read twice.');

        $this->http = $this->linked(['/blog/latest' => $this->undated('Latest'), '/blog/about' => '<title>About us</title><p>We are a team of people who write.</p>', ...$first]);
        $this->crawl($source);
        $this->assertEqualsCanonicalizing(['New', 'Latest'], $this->titles());
        $latest = $this->entityManager->getRepository(Article::class)->findOneBy(['title' => 'Latest']);
        $this->assertGreaterThan(new DateTimeImmutable('-1 minute'), $latest?->getPublishedAt(), 'A new link has just been published.');
    }

    public function testAnArticleErasedWithTimeDoesNotComeBack(): void
    {
        $pages = ['/blog/new' => $this->article('New', '-1 day'), '/blog/undated' => $this->undated('Undated')];
        $source = $this->source(self::SITE.'/blog');
        $this->http = $this->linked($pages);
        $this->crawl($source);
        $this->http = $this->linked([...$pages, '/blog/latest' => $this->undated('Latest')]);
        $this->crawl($source);
        $this->crawl($source);
        $this->entityManager->createQuery('DELETE FROM '.Article::class)->execute();
        $this->crawl($source);
        $this->assertSame([], $this->titles());
    }

    public function testARedesignIsANewStartingPointAndAnEmptyPageIsAnError(): void
    {
        $source = $this->source(self::SITE.'/blog');
        $this->http = $this->linked(['/blog/new' => $this->article('New', '-1 day')]);
        $this->crawl($source);

        $this->http = $this->linked(['/blog/2026/new-address' => $this->undated('Moved'), '/blog/2026/other' => $this->article('Other', '-2 days')]);
        $this->crawl($source);
        $this->assertEqualsCanonicalizing(['New', 'Other'], $this->titles());

        $this->http = $this->linked([]);
        $this->crawl($source);
        $this->assertSame(['error', 'no_feed', false, false], [$source->getStatus(), $source->getErrorCode(), $source->isReadFromPages(), $source->isReadFromLinks()]);
    }

    public function testUndatedPagesAreFollowedOnlyWhereArticlesAreExpected(): void
    {
        $pages = ['/blog/first-long-title' => $this->undated('First'), '/blog/second-long-title' => $this->undated('Second')];
        $blog = $this->source(self::SITE.'/blog');
        $this->http = $this->linked($pages);
        $this->crawl($blog);
        $this->assertSame('no_feed', $blog->getErrorCode(), 'Two pages are not a blog.');

        $pages['/blog/third-long-title'] = $this->undated('Third');
        $this->http = $this->linked($pages);
        $this->crawl($blog);
        $this->assertSame([null, []], [$blog->getErrorCode(), $this->titles()]);

        $home = $this->source(self::SITE.'/');
        $this->crawl($home);
        $this->assertSame('no_feed', $home->getErrorCode(), 'A home page links to anything.');
    }

    public function testDeadLinksDoNotStopASite(): void
    {
        $source = $this->source(self::SITE.'/blog');
        $this->http = $this->linked(['/blog/a' => null, '/blog/b' => null, '/blog/c' => null, '/blog/new' => $this->article('New', '-1 day')]);
        $this->crawl($source);
        $this->assertSame(['active', ['New']], [$source->getStatus(), $this->titles()]);
    }

    /** @param array<string, ?string> $pages by path, all of them linked from the blog; null for a dead link */
    private function linked(array $pages): MockHttpClient
    {
        $links = implode('', array_map(static fn (string $path): string => '<a href="'.$path.'">Read</a>', array_keys($pages)));
        $page = '<title>My blog</title>'.$links;
        $answers = [...$pages, '/' => $page, '/blog' => $page];

        return new MockHttpClient(static function (string $method, string $url) use ($answers): MockResponse {
            $answer = $answers[substr($url, strlen(self::SITE))] ?? null;

            return null === $answer ? new MockResponse('', ['http_code' => 404]) : new MockResponse($answer);
        });
    }

    private function undated(string $title): string
    {
        return '<title>'.$title.'</title><p>'.str_repeat('Text of the article, long enough. ', 30).'</p>';
    }

    /** @param array<string, string> $pages by path, all of them in the list of the site */
    private function site(array $pages): MockHttpClient
    {
        $list = '';
        foreach (array_keys($pages) as $path) {
            $list .= '<url><loc>'.self::SITE.$path.'</loc><lastmod>'.new DateTimeImmutable()->format('Y-m-d').'</lastmod></url>';
        }
        $answers = [...$pages, '' => '<title>My site</title><p>Hello</p>', '/' => '<title>My site</title><p>Hello</p>'];

        if ([] !== $pages) {
            $answers['/sitemap.xml'] = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$list.'</urlset>';
        }

        return new MockHttpClient(static function (string $method, string $url) use ($answers): MockResponse {
            $path = substr($url, strlen(self::SITE));

            return isset($answers[$path]) ? new MockResponse($answers[$path]) : new MockResponse('', ['http_code' => 404]);
        });
    }

    private function article(string $title, string $age): string
    {
        return '<title>'.$title.'</title><meta property="article:published_time" content="'.new DateTimeImmutable($age)->format(DATE_ATOM).'"><p>Text of the article, long enough to be read.</p>';
    }

    /** @return list<string> */
    private function titles(): array
    {
        return array_map(static fn (Article $article): string => $article->getTitle(), $this->entityManager->getRepository(Article::class)->findAll());
    }

    private function rss(): string
    {
        $items = '';
        for ($i = 1; $i <= $this->items; ++$i) {
            $items .= '<item><guid>'.$i.'</guid><title>'.str_repeat('Long title ', 100).'</title><link>https://example.com/'.$i.'</link><pubDate>'.$this->publishedAt($i)->format(DATE_RSS).'</pubDate></item>';
        }

        return '<rss version="2.0"><channel><title>Example blog</title><link>https://example.com</link><description>d</description>'.$items.'</channel></rss>';
    }

    private function publishedAt(int $item): DateTimeImmutable
    {
        return new DateTimeImmutable($item > $this->recent ? '-31 days' : '-1 day')->modify('+'.$item.' seconds');
    }

    private function source(string $url): Feed
    {
        $feed = new Feed()->setOwner($this->owner)->setCategory($this->category)->setUrl($url)->setTitle($url);
        $this->entityManager->persist($feed);
        $this->entityManager->flush();

        return $feed;
    }

    private function crawl(Feed $feed): void
    {
        $container = self::getContainer();
        $handler = new CrawlFeedMessageHandler($container->get(FeedRepositoryInterface::class), new LaminasFeedRssFetcher($this->http), $this->entityManager, new NullLogger(), $container->get(UsageBudget::class), $container->get(SourcePolicy::class), true, $container->get(JobLock::class), new WebsiteCrawler(new HttpWebsiteReader($this->http), new LaminasFeedRssFetcher($this->http), $container->get(FeedRepositoryInterface::class)));
        $handler(new CrawlFeedMessage($feed->getId()->toRfc4122()));
    }
}
