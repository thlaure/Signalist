<?php

declare(strict_types=1);

namespace App\Domain\Digest\Service;

use App\Domain\AI\Service\ArticleAnonymizer;
use App\Domain\AI\Service\ArticleTextCleaner;
use App\Domain\Digest\DTO\SelectedArticle;
use App\Entity\Article;
use App\Entity\Feed;
use App\Entity\Organization;
use App\Entity\OrganizationMember;
use App\Entity\WeeklyDigest;

use function array_shift;
use function count;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;

use function in_array;

use const PHP_URL_SCHEME;
use const PHP_URL_USER;

/**
 * Shares the places of an edition between the sources: one article each, then a second one if places are left.
 * The least recently quoted sources go first, so every source that publishes gets its turn within a few weeks.
 */
final readonly class ArticleSelector
{
    private const string WEEKLY_WINDOW = '-1 week';

    /** A new user has no history yet: look further back to have something to show. */
    private const string FIRST_WINDOW = DigestLimits::OLDEST_ARTICLE;

    private const int MAX_TITLE = 300;

    /** Spare articles per place, because duplicates and empty articles are skipped. */
    private const int CANDIDATES_PER_PLACE = 5;

    public function __construct(private EntityManagerInterface $em, private SourcePolicy $sources, private ArticleTextCleaner $cleaner, private ArticleAnonymizer $anonymizer, private DigestLimits $limits)
    {
    }

    /** @return list<SelectedArticle> */
    public function select(WeeklyDigest $digest, ?int $limit = null, ?int $perSource = null, bool $includeQuoted = false): array
    {
        $limit ??= $this->limits->articlesPerDigest;
        $perSource ??= $this->limits->articlesPerSource;
        // Dates are stored to the second: include the articles read during the current one.
        $end = $digest->isFirst() ? new DateTimeImmutable('+1 second') : new DateTimeImmutable($digest->getPeriod().' 08:00:00', new DateTimeZone('UTC'));
        $start = $end->modify($digest->isFirst() ? self::FIRST_WINDOW : self::WEEKLY_WINDOW);
        $queues = array_map(fn (Feed $feed): array => $this->candidates($feed, $start, $end), $this->leastRecentlyQuotedFirst($digest));
        $seen = $includeQuoted ? [] : $this->alreadyQuotedUrls($digest);
        $selected = [];
        for ($round = 0; $round < $perSource; ++$round) {
            foreach ($queues as &$queue) {
                if (count($selected) >= $limit) {
                    return $selected;
                }
                $article = $this->nextUsable($queue, $seen, $digest);

                if ($article instanceof SelectedArticle) {
                    $seen[$article->url] = true;
                    $selected[] = $article;
                }
            }
            unset($queue);
        }

        return $selected;
    }

    /** @return list<Feed> */
    private function leastRecentlyQuotedFirst(WeeklyDigest $digest): array
    {
        $feeds = $this->sources->active($digest->getScope());
        // Never quoted sources sort before all dates. The sort is stable: equal sources stay in creation order.
        usort($feeds, static fn (Feed $a, Feed $b): int => $a->getLastDigestAt() <=> $b->getLastDigestAt());

        return $feeds;
    }

    /** @return list<Article> newest first */
    private function candidates(Feed $feed, DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        /** @var list<Article> $articles */
        $articles = $this->em->createQuery('SELECT a, COALESCE(a.publishedAt, a.createdAt) AS HIDDEN newest FROM '.Article::class.' a WHERE a.feed = :feed AND a.createdAt >= :start AND a.createdAt < :end AND (a.publishedAt IS NULL OR (a.publishedAt >= :start AND a.publishedAt < :end)) ORDER BY newest DESC, a.id DESC')
            ->setParameter('feed', $feed)->setParameter('start', $start)->setParameter('end', $end)
            ->setMaxResults($this->limits->articlesPerSource * self::CANDIDATES_PER_PLACE)->getResult();

        return $articles;
    }

    /**
     * Keep citations from other editions from resurfacing under new RSS GUIDs. A team and its members each have their own history.
     *
     * @return array<string, true>
     */
    private function alreadyQuotedUrls(WeeklyDigest $digest): array
    {
        $team = $digest->getOrganization();
        // Every member holds a copy of each team edition, so count editions and not copies.
        $limit = 100 * max(1, $team?->getMembers()->count() ?? 1);
        $urls = [];
        foreach ($this->em->getRepository(WeeklyDigest::class)->findBy($team instanceof Organization ? ['organization' => $team] : ['owner' => $digest->getOwner(), 'organization' => null], ['period' => 'DESC'], $limit) as $other) {
            foreach ($other->getId()->equals($digest->getId()) ? [] : $other->getItems() as $item) {
                $urls[$item['url']] = true;
            }
        }

        return $urls;
    }

    /**
     * @param list<Article> $queue consumed up to the returned article
     * @param array<string, true> $seen
     */
    private function nextUsable(array &$queue, array $seen, WeeklyDigest $digest): ?SelectedArticle
    {
        while (($article = array_shift($queue)) instanceof Article) {
            $url = preg_replace('/#.*$/', '', $article->getUrl()) ?? $article->getUrl();

            if (isset($seen[$url]) || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) || null !== parse_url($url, PHP_URL_USER)) {
                continue;
            }
            $names = [$article->getAuthor() ?? '', ...$this->readers($digest)];
            $text = $this->anonymize(mb_substr($article->getSummary() ?? $article->getContent() ?? '', 0, 16000), $names);

            if ('' === $text) {
                continue;
            }

            return new SelectedArticle(
                title: mb_substr($this->cleaner->clean($article->getTitle()), 0, self::MAX_TITLE),
                url: $url,
                source: $this->cleaner->clean($article->getFeed()->getTitle()),
                promptTitle: mb_substr($this->anonymize($article->getTitle(), $names), 0, self::MAX_TITLE),
                promptText: mb_substr($text, 0, $this->limits->charactersPerArticle),
                feedId: $article->getFeed()->getId(),
            );
        }

        return null;
    }

    /** @return list<string> */
    private function readers(WeeklyDigest $digest): array
    {
        $team = $digest->getOrganization();

        return $team instanceof Organization
            ? array_values($team->getMembers()->map(static fn (OrganizationMember $member): string => $member->getUser()->getDisplayName())->toArray())
            : [$digest->getOwner()->getDisplayName()];
    }

    /** @param list<string> $names */
    private function anonymize(string $html, array $names): string
    {
        return $this->anonymizer->anonymize($this->cleaner->clean($html), $names);
    }
}
