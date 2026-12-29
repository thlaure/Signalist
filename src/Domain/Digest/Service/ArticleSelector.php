<?php

declare(strict_types=1);

namespace App\Domain\Digest\Service;

use App\Domain\AI\Service\ArticleAnonymizer;
use App\Domain\AI\Service\ArticleTextCleaner;
use App\Domain\Digest\DTO\SelectedArticle;
use App\Entity\Article;
use App\Entity\Feed;
use App\Entity\Organization;
use App\Entity\WeeklyDigest;

use function array_shift;
use function count;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

use function in_array;
use function is_array;
use function is_string;

use const PHP_URL_SCHEME;
use const PHP_URL_USER;

/**
 * Finds the articles an edition may quote, then keeps the most useful ones.
 * Between equally useful articles, each source gets one place before any gets two, and the least recently quoted go first.
 */
final readonly class ArticleSelector
{
    private const string WEEKLY_WINDOW = '-1 week';

    /** Someone who changes the day of their email can wait up to ten days: see DeliveryScheduleHandler. */
    private const string LONGEST_WINDOW = '-10 days';

    /** A new user has no history yet: look further back to have something to show. */
    private const string FIRST_WINDOW = DigestLimits::OLDEST_ARTICLE;

    private const int MAX_TITLE = 300;

    private const int MAX_SOURCE = 80;

    /** The newest ones. Duplicates and empty articles count, but are skipped. */
    private const int CANDIDATES_PER_SOURCE = 10;

    private const int MAX_CANDIDATES = 60;

    /** Full articles can be very long, and only their beginning reaches the AI. */
    private const int MAX_HTML = 100000;

    public function __construct(private EntityManagerInterface $em, private SourcePolicy $sources, private ArticleTextCleaner $cleaner, private ArticleAnonymizer $anonymizer, private DigestLimits $limits)
    {
    }

    /** @return list<SelectedArticle> the newest article of each source, then the second newest of each, and so on */
    public function candidates(WeeklyDigest $digest): array
    {
        // Dates are stored to the second: include the articles read during the current one.
        $end = $digest->getCutoffAt() ?? new DateTimeImmutable('+1 second');
        $start = $digest->isFirst() ? $end->modify(self::FIRST_WINDOW) : $this->weekBefore($digest, $end);
        $queues = array_map(fn (Feed $feed): array => $this->newestOf($feed, $start, $end), $this->leastRecentlyQuotedFirst($digest));
        $seen = $this->alreadyQuotedUrls($digest);
        $selected = [];
        for ($round = 0; $round < self::CANDIDATES_PER_SOURCE; ++$round) {
            foreach ($queues as &$queue) {
                if (count($selected) >= self::MAX_CANDIDATES) {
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

    /**
     * @param list<SelectedArticle> $candidates in the order of candidates(), which settles equal scores
     * @param list<float> $scores of the candidates, higher is more useful
     * @param array<string, float> $sourceOpinions of the reader, from -1 to 1, by title of the source
     *
     * @return array{list<SelectedArticle>, list<SelectedArticle>} the articles to keep and the others, most useful first
     */
    public function pick(array $candidates, array $scores, array $sourceOpinions = []): array
    {
        foreach ($candidates as $index => $article) {
            $scores[$index] = ($scores[$index] ?? 0.0) + ($sourceOpinions[$article->source] ?? 0.0);
        }
        $order = array_keys($candidates);
        usort($order, static fn (int $a, int $b): int => $scores[$b] <=> $scores[$a]);
        $places = [];
        $picked = [];
        $others = [];
        foreach ($order as $index) {
            $source = $candidates[$index]->feedId->toRfc4122();

            if (count($picked) < $this->limits->articlesPerDigest && ($places[$source] ?? 0) < $this->limits->articlesPerSource) {
                $places[$source] = ($places[$source] ?? 0) + 1;
                $picked[] = $candidates[$index];
            } else {
                $others[] = $candidates[$index];
            }
        }

        return [$picked, $others];
    }

    /** Goes back to the previous edition when it is a little older than a week, so no article is lost between the two. */
    private function weekBefore(WeeklyDigest $digest, DateTimeImmutable $end): DateTimeImmutable
    {
        $week = $end->modify(self::WEEKLY_WINDOW);
        $condition = $digest->getOrganization() instanceof Organization ? 'd.organization = :scope' : 'd.owner = :scope AND d.organization IS NULL';
        $previous = $this->em->createQuery('SELECT MAX(d.cutoffAt) FROM '.WeeklyDigest::class.' d WHERE '.$condition.' AND d.cutoffAt < :end AND d.cutoffAt >= :oldest')
            ->setParameter('scope', $digest->getScope())->setParameter('end', $end)->setParameter('oldest', $end->modify(self::LONGEST_WINDOW))->getSingleScalarResult();

        return is_string($previous) ? min($week, new DateTimeImmutable($previous)) : $week;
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
    private function newestOf(Feed $feed, DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        /** @var list<Article> $articles */
        $articles = $this->em->createQuery('SELECT a, COALESCE(a.publishedAt, a.createdAt) AS HIDDEN newest FROM '.Article::class.' a WHERE a.feed = :feed AND a.createdAt >= :start AND a.createdAt < :end AND (a.publishedAt IS NULL OR (a.publishedAt >= :oldest AND a.publishedAt < :end)) ORDER BY newest DESC, a.id DESC')
            ->setParameter('feed', $feed)->setParameter('start', $start)->setParameter('end', $end)
            // An article published just before the last email may have been read just after it.
            ->setParameter('oldest', $start->modify('-1 day'))
            ->setMaxResults(self::CANDIDATES_PER_SOURCE)->getResult();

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
        // Every member of a team holds a copy of each edition: one of them is enough.
        $editions = $this->em->getConnection()->fetchFirstColumn(
            "SELECT DISTINCT ON (period, kind) items FROM weekly_digest WHERE id != :id AND items::text != '[]' AND ".($team instanceof Organization ? 'organization_id = :scope' : 'organization_id IS NULL AND owner_id = :scope').' ORDER BY period DESC, kind LIMIT 100',
            ['id' => $digest->getId()->toRfc4122(), 'scope' => ($team ?? $digest->getOwner())->getId()->toRfc4122()],
        );
        $urls = [];
        foreach ($editions as $items) {
            foreach ((array) json_decode(is_string($items) ? $items : '[]', true) as $item) {
                if (is_array($item) && is_string($item['url'] ?? null)) {
                    $urls[$item['url']] = true;
                }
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
            $names = [$article->getAuthor() ?? '', ...$digest->getReaderNames()];
            $text = $this->anonymizer->anonymize($this->beginning($article), $names);

            if ('' === $text) {
                continue;
            }

            return new SelectedArticle(
                title: mb_substr($this->cleaner->clean($article->getTitle()), 0, self::MAX_TITLE),
                url: $url,
                source: $this->cleaner->clean($article->getFeed()->getTitle()),
                promptTitle: mb_substr($this->anonymize($article->getTitle(), $names), 0, self::MAX_TITLE),
                promptText: mb_substr($text, 0, $this->limits->charactersPerArticle),
                promptSource: mb_substr($this->anonymize($article->getFeed()->getTitle(), $names), 0, self::MAX_SOURCE),
                feedId: $article->getFeed()->getId(),
            );
        }

        return null;
    }

    /** Many feeds give a one-line summary next to the whole article: keep the longer of the two. */
    private function beginning(Article $article): string
    {
        $texts = array_map(fn (?string $html): string => $this->cleaner->clean(mb_substr($html ?? '', 0, self::MAX_HTML)), [$article->getSummary(), $article->getContent()]);
        $longest = mb_strlen($texts[1]) > mb_strlen($texts[0]) ? $texts[1] : $texts[0];

        // Twice the limit, so that the final cut never splits a name before it is anonymized.
        return mb_substr($longest, 0, 2 * $this->limits->charactersPerArticle);
    }

    /** @param list<string> $names */
    private function anonymize(string $html, array $names): string
    {
        return $this->anonymizer->anonymize($this->cleaner->clean($html), $names);
    }
}
