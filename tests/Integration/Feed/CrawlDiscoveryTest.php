<?php

declare(strict_types=1);

namespace App\Tests\Integration\Feed;

use App\Domain\Billing\Service\UsageBudget;
use App\Domain\Digest\Handler\SourceHandler;
use App\Domain\Digest\Service\SourcePolicy;
use App\Domain\Feed\Message\CrawlFeedMessage;
use App\Domain\Feed\MessageHandler\CrawlFeedMessageHandler;
use App\Domain\Feed\Port\FeedRepositoryInterface;
use App\Entity\Article;
use App\Entity\Category;
use App\Entity\Feed;
use App\Entity\User;
use App\Infrastructure\Async\JobLock;
use App\Infrastructure\RSS\LaminasFeedRssFetcher;
use App\Tests\Integration\DatabaseTestCase;

use const DATE_RSS;

use DateTimeImmutable;
use Psr\Log\NullLogger;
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
        $this->http = new MockHttpClient(new MockResponse('<html><body>Hello</body></html>'));
        $source = $this->source(self::SITE);
        $this->crawl($source);
        $this->assertSame(['error', 'No RSS or Atom feed was found at this address.'], [$source->getStatus(), $source->getLastError()]);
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
        $handler = new CrawlFeedMessageHandler($container->get(FeedRepositoryInterface::class), new LaminasFeedRssFetcher($this->http), $this->entityManager, new NullLogger(), $container->get(UsageBudget::class), $container->get(SourcePolicy::class), true, $container->get(JobLock::class));
        $handler(new CrawlFeedMessage($feed->getId()->toRfc4122()));
    }
}
