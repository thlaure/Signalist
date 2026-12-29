<?php

declare(strict_types=1);

namespace App\Domain\Feed\Service;

use App\Domain\Digest\Service\DigestLimits;
use App\Domain\Feed\DTO\WebsitePage;
use App\Domain\Feed\Exception\NoFeedFoundException;
use App\Domain\Feed\Exception\WebsiteRefusesException;
use App\Domain\Feed\Port\FeedRepositoryInterface;
use App\Domain\Feed\Port\RssFetcherInterface;
use App\Domain\Feed\Port\WebsiteReaderInterface;
use App\Entity\Feed;
use App\Infrastructure\RSS\RssFetchedArticle;
use App\Infrastructure\RSS\RssFetchResult;

use function count;

use DateTimeImmutable;

use function in_array;

use const PHP_URL_PATH;

use RuntimeException;

/** Follows a site that announces no feed: a feed at a usual address, or else the new pages of its sitemap, or else the new links of the page. */
final readonly class WebsiteCrawler
{
    /** Per crawl, so that no site gets many requests at once. */
    private const int MAX_PAGES_READ = 10;

    private const int MAX_ARTICLES = 5;

    private const int MAX_FAILURES = 3;

    private const int MAX_GUID = 512;

    /** Pages with enough text and no date, for a list of them to look like a blog. */
    private const int ENOUGH_UNDATED = 3;

    public function __construct(private WebsiteReaderInterface $website, private RssFetcherInterface $feeds, private FeedRepositoryInterface $repository)
    {
    }

    /** For a site seen for the first time, or that could not be read last time. */
    public function discover(Feed $feed): RssFetchResult
    {
        foreach ($this->website->likelyFeeds($feed->getUrl()) as $address) {
            try {
                $result = $this->feeds->fetch($address);
            } catch (RuntimeException) {
                continue;
            }

            if ([] !== $result->articles) {
                return new RssFetchResult($result->feedTitle, $result->articles, $result->discoveredUrl ?? $address);
            }
        }

        try {
            return $this->read($feed, false);
        } catch (NoFeedFoundException) {
            return $this->read($feed, true);
        }
    }

    /** Reads the pages listed since the last crawl, and remembers those that are not articles. */
    public function readPages(Feed $feed): RssFetchResult
    {
        return $this->read($feed, $feed->isReadFromLinks());
    }

    private function read(Feed $feed, bool $fromLinks): RssFetchResult
    {
        $site = $fromLinks ? $this->website->links($feed->getUrl()) : $this->website->open($feed->getUrl());
        $listed = array_values(array_filter($site->pages, static fn (WebsitePage $page): bool => mb_strlen($page->url) <= self::MAX_GUID));
        $known = $this->repository->knownGuids($feed, $this->addresses($listed));
        $seen = array_values(array_filter($listed, static fn (WebsitePage $page): bool => $feed->ignoresPage($page->url) || in_array($page->url, $known, true)));
        // Links that are all unknown come from a redesign, not from a day of many articles: start again from there.
        $isNew = !$feed->isReadFromPages() || ($fromLinks && [] === $seen);
        $oldest = new DateTimeImmutable(DigestLimits::OLDEST_ARTICLE);
        // Also the older ones at first: a quiet site must prove that it has articles.
        $pages = $isNew ? $listed : array_filter($listed, static fn (WebsitePage $page): bool => (!$page->changedAt instanceof DateTimeImmutable || $page->changedAt >= $oldest) && !$feed->ignoresPage($page->url));
        $articles = [];
        $dismissed = [];
        $isDated = [] !== $known;
        $undated = 0;
        $read = 0;
        $failures = 0;
        foreach ($pages as $page) {
            if (count($articles) >= self::MAX_ARTICLES || $read >= self::MAX_PAGES_READ) {
                break;
            }

            if (in_array($page->url, $known, true)) {
                continue;
            }
            ++$read;

            try {
                $article = $this->website->article($page->url);
            } catch (WebsiteRefusesException $e) {
                throw $e;
            } catch (RuntimeException $e) {
                if (in_array($e->getCode(), [404, 410], true)) {
                    $dismissed[] = $page->url;

                    continue;
                }

                if (++$failures >= self::MAX_FAILURES) {
                    throw $e;
                }

                continue;
            }

            if ($article instanceof RssFetchedArticle && !$article->publishedAt instanceof DateTimeImmutable) {
                ++$undated;
                // A link that was not there last time has just been published. The date of a sitemap may be the one of a correction.
                $article = $fromLinks && !$isNew ? $this->publishedNow($article) : null;
            } elseif ($article instanceof RssFetchedArticle) {
                $isDated = true;
            }

            if ($article instanceof RssFetchedArticle && $article->publishedAt >= $oldest) {
                $articles[] = $article;
            } else {
                $dismissed[] = $page->url;
            }
        }

        $hasArticles = $isDated || ($fromLinks && $undated >= self::ENOUGH_UNDATED && '' !== trim((string) parse_url($feed->getUrl(), PHP_URL_PATH), '/'));

        // Later on, a few new pages that are not articles are normal. Many of them mean that the site has changed.
        if (!$hasArticles && ($isNew || $read >= self::MAX_PAGES_READ)) {
            throw new NoFeedFoundException('None of the pages looks like an article.');
        }

        if ($fromLinks) {
            // The first visit is the starting point: what is already there is not news, unless its page says so.
            $dismissed = [...$dismissed, ...$this->addresses($isNew ? $listed : $seen)];
            // An article is remembered once it is stored: the crawl may still leave it for the next time.
            $dismissed = array_diff($dismissed, array_map(static fn (RssFetchedArticle $article): string => $article->guid, $articles));
        }
        $feed->ignorePages(...$dismissed);
        $feed->setReadFromPages(true, $fromLinks);

        return new RssFetchResult($site->title, $articles);
    }

    /**
     * @param list<WebsitePage> $pages
     *
     * @return list<string>
     */
    private function addresses(array $pages): array
    {
        return array_map(static fn (WebsitePage $page): string => $page->url, $pages);
    }

    private function publishedNow(RssFetchedArticle $article): RssFetchedArticle
    {
        return new RssFetchedArticle($article->guid, $article->title, $article->url, $article->summary, $article->content, $article->author, $article->imageUrl, new DateTimeImmutable());
    }
}
