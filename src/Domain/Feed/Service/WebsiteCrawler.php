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

use RuntimeException;

/** Follows a site that announces no feed: a feed at a usual address, or else the new pages that the site lists. */
final readonly class WebsiteCrawler
{
    /** Per crawl, so that no site gets many requests at once. */
    private const int MAX_PAGES_READ = 10;

    private const int MAX_ARTICLES = 5;

    private const int MAX_FAILURES = 3;

    private const int MAX_GUID = 512;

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

        return $this->readPages($feed);
    }

    /** Reads the pages listed since the last crawl, and remembers those that are not articles. */
    public function readPages(Feed $feed): RssFetchResult
    {
        $isNew = !$feed->isReadFromPages();
        $site = $this->website->open($feed->getUrl());
        $oldest = new DateTimeImmutable(DigestLimits::OLDEST_ARTICLE);
        // Also the older ones at first: a quiet site must prove that it has articles.
        $pages = array_filter($site->pages, static fn (WebsitePage $page): bool => mb_strlen($page->url) <= self::MAX_GUID && ($isNew || ($page->changedAt >= $oldest && !$feed->ignoresPage($page->url))));
        $known = $this->repository->knownGuids($feed, array_values(array_map(static fn (WebsitePage $page): string => $page->url, $pages)));
        $hasArticles = [] !== $known;
        $articles = [];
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
                if (++$failures >= self::MAX_FAILURES) {
                    throw $e;
                }

                continue;
            }
            $hasArticles = $hasArticles || $article instanceof RssFetchedArticle;

            if ($article instanceof RssFetchedArticle && $article->publishedAt >= $oldest) {
                $articles[] = $article;
            } else {
                $feed->ignorePage($page->url);
            }
        }

        // Later on, a few new pages that are not articles are normal. Many of them mean that the site has changed.
        if (!$hasArticles && ($isNew || $read >= self::MAX_PAGES_READ)) {
            throw new NoFeedFoundException('None of the pages looks like an article.');
        }
        $feed->setReadFromPages(true);

        return new RssFetchResult($site->title, $articles);
    }
}
