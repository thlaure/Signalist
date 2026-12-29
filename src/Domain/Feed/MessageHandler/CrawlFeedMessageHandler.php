<?php

declare(strict_types=1);

namespace App\Domain\Feed\MessageHandler;

use App\Domain\Billing\Service\UsageBudget;
use App\Domain\Digest\Service\DigestLimits;
use App\Domain\Digest\Service\SourcePolicy;
use App\Domain\Feed\Exception\NoFeedFoundException;
use App\Domain\Feed\Exception\WebsiteRefusesException;
use App\Domain\Feed\Message\CrawlFeedMessage;
use App\Domain\Feed\Port\FeedRepositoryInterface;
use App\Domain\Feed\Port\RssFetcherInterface;
use App\Domain\Feed\Service\WebsiteCrawler;
use App\Entity\Article;
use App\Entity\Feed;
use App\Entity\Organization;
use App\Infrastructure\Async\JobLock;
use App\Infrastructure\RSS\RssFetchedArticle;
use App\Infrastructure\RSS\RssFetchResult;

use function array_slice;

use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class CrawlFeedMessageHandler
{
    private const int MAX_ENTRIES = 100;

    /** Twenty sources share a daily budget of 100 articles: no source may use it all in one crawl. */
    private const int MAX_NEW_ARTICLES_IN_MVP = 5;

    private const int MAX_TITLE = 500;

    private const int MAX_NAME = 255;

    private const int MAX_GUID = 512;

    private const int MAX_URL = 2048;

    public function __construct(
        private FeedRepositoryInterface $feedRepository,
        private RssFetcherInterface $rssFetcher,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        private ?UsageBudget $budget = null,
        private ?SourcePolicy $sources = null,
        private bool $mvpEnabled = false,
        private ?JobLock $jobLock = null,
        private ?WebsiteCrawler $websites = null,
    ) {
    }

    public function __invoke(CrawlFeedMessage $message): void
    {
        if ($this->jobLock instanceof JobLock) {
            $this->jobLock->run('crawl-'.$message->feedId, fn () => $this->crawl($message));

            return;
        }
        $this->crawl($message);
    }

    private function crawl(CrawlFeedMessage $message): void
    {
        $feed = $this->feedRepository->find($message->feedId);

        if (!$feed instanceof Feed) {
            $this->logger->warning('Feed not found for crawling', ['feedId' => $message->feedId]);

            return;
        }

        $team = $feed->getOrganization();
        // A team keeps reading its sources whatever happens to the account of the person who added them.
        $isOwnerStopped = !$team instanceof Organization && ($feed->getOwner()->isDeleted() || $feed->getOwner()->isProcessingRestricted());

        if ('rss' !== $feed->getSource() || $isOwnerStopped || Feed::STATUS_PAUSED === $feed->getStatus()) {
            return;
        }

        if ($this->mvpEnabled && $this->sources instanceof SourcePolicy && $this->sources->needsSelection($team ?? $feed->getOwner())) {
            return;
        }

        try {
            $result = $this->read($feed);

            // Update feed title if it was auto-generated from URL
            if ($feed->getTitle() === $feed->getUrl()) {
                $feed->setTitle(mb_substr($result->feedTitle, 0, self::MAX_NAME));
            }

            if (null !== $result->discoveredUrl && !$this->adoptUrl($feed, $result->discoveredUrl)) {
                $this->pauseDuplicate($feed);

                return;
            }

            $newArticlesCount = 0;
            $maxNewArticles = $this->mvpEnabled ? self::MAX_NEW_ARTICLES_IN_MVP : self::MAX_ENTRIES;
            $entries = $this->newestFirst($result->articles);
            $seenGuids = array_fill_keys($this->feedRepository->knownGuids($feed, array_map(static fn (RssFetchedArticle $entry): string => $entry->guid, $entries)), true);
            foreach ($entries as $fetchedArticle) {
                if ($newArticlesCount >= $maxNewArticles) {
                    break;
                }

                if (isset($seenGuids[$fetchedArticle->guid])) {
                    continue;
                }

                if ($this->budget instanceof UsageBudget && !$this->budget->article($feed->getOwner(), $feed->getOrganization())) {
                    break;
                }

                $seenGuids[$fetchedArticle->guid] = true;
                $article = new Article();
                $article->setGuid($fetchedArticle->guid);
                $article->setTitle(mb_substr($fetchedArticle->title, 0, self::MAX_TITLE));
                $article->setUrl($fetchedArticle->url);
                $article->setSummary($fetchedArticle->summary);
                $article->setContent($fetchedArticle->content);
                $article->setAuthor(null === $fetchedArticle->author ? null : mb_substr($fetchedArticle->author, 0, self::MAX_NAME));
                $article->setImageUrl($fetchedArticle->imageUrl);
                $article->setPublishedAt($fetchedArticle->publishedAt);
                $article->setFeed($feed);

                $this->entityManager->persist($article);
                ++$newArticlesCount;
            }

            $feed->setStatus(Feed::STATUS_ACTIVE);
            $feed->setLastError(null);
            $feed->setErrorCode(null);
            $feed->setLastFetchedAt(new DateTimeImmutable());
            $feed->setUpdatedAt(new DateTimeImmutable());

            $this->entityManager->flush();

            $this->logger->info('Feed crawled successfully', [
                'feedId' => $feed->getId()->toRfc4122(),
                'newArticles' => $newArticlesCount,
            ]);
        } catch (Exception $e) {
            $feed->setLastFetchedAt(new DateTimeImmutable());
            $feed->setStatus(Feed::STATUS_ERROR);
            [$code, $message] = match (true) {
                $e instanceof WebsiteRefusesException => [Feed::ERROR_REFUSED, 'This site does not want to be read automatically.'],
                $e instanceof NoFeedFoundException => [Feed::ERROR_NO_FEED, 'No article could be found at this address.'],
                default => [Feed::ERROR_UNREACHABLE, 'Feed could not be fetched. Check the URL and try again.'],
            };
            $feed->setErrorCode($code);
            $feed->setLastError($message);

            if ($e instanceof NoFeedFoundException) {
                // The site has changed: look for a feed again next time.
                $feed->setReadFromPages(false);
            }
            $feed->setUpdatedAt(new DateTimeImmutable());

            $this->feedRepository->save($feed);

            $this->logger->error('Failed to crawl feed', [
                'feedId' => $feed->getId()->toRfc4122(),
                'exceptionType' => $e::class,
            ]);
        }
    }

    private function read(Feed $feed): RssFetchResult
    {
        if (!$this->websites instanceof WebsiteCrawler) {
            return $this->rssFetcher->fetch($feed->getUrl());
        }

        if ($feed->isReadFromPages()) {
            return $this->websites->readPages($feed);
        }

        try {
            return $this->rssFetcher->fetch($feed->getUrl());
        } catch (NoFeedFoundException) {
            return $this->websites->discover($feed);
        }
    }

    /**
     * Entries too long to be stored are left out, so that one of them cannot block its whole source.
     * In MVP mode so are entries too old for any digest, before they count in the daily budget.
     *
     * @param RssFetchedArticle[] $articles
     *
     * @return list<RssFetchedArticle>
     */
    private function newestFirst(array $articles): array
    {
        $oldest = $this->mvpEnabled ? new DateTimeImmutable(DigestLimits::OLDEST_ARTICLE) : null;
        $articles = array_filter($articles, static fn (RssFetchedArticle $article): bool => mb_strlen($article->guid) <= self::MAX_GUID
            && mb_strlen($article->url) <= self::MAX_URL
            && (!$oldest instanceof DateTimeImmutable || !$article->publishedAt instanceof DateTimeImmutable || $article->publishedAt >= $oldest));
        usort($articles, static fn (RssFetchedArticle $a, RssFetchedArticle $b): int => $b->publishedAt <=> $a->publishedAt);

        return array_slice($articles, 0, self::MAX_ENTRIES);
    }

    /** @return bool false when the owner, or their team, already has this feed among their sources */
    private function adoptUrl(Feed $feed, string $url): bool
    {
        return $this->entityManager->wrapInTransaction(function () use ($feed, $url): bool {
            // The same lock as when a source is added: two sources cannot take the same URL at the same time.
            $team = $feed->getOrganization();
            $this->entityManager->lock($team ?? $feed->getOwner(), LockMode::PESSIMISTIC_WRITE);
            $existing = $this->entityManager->getRepository(Feed::class)->findOneBy(['url' => $url, 'organization' => $team, ...($team instanceof Organization ? [] : ['owner' => $feed->getOwner()])]);

            if ($existing instanceof Feed && $existing !== $feed) {
                return false;
            }
            $feed->setUrl($url);

            return true;
        });
    }

    /** Paused sources are not crawled again and do not count in the plan. The user can read why, then remove it. */
    private function pauseDuplicate(Feed $feed): void
    {
        $feed->setStatus(Feed::STATUS_PAUSED);
        $feed->setErrorCode(Feed::ERROR_DUPLICATE);
        $feed->setLastError('The feed of this site is already in your sources.');
        $feed->setLastFetchedAt(new DateTimeImmutable());
        $feed->setUpdatedAt(new DateTimeImmutable());
        $this->entityManager->flush();
    }
}
