<?php

declare(strict_types=1);

namespace App\Tests\Integration\Digest;

use App\Domain\Digest\DTO\SelectedArticle;
use App\Domain\Digest\Service\ArticleSelector;
use App\Entity\Article;
use App\Entity\Category;
use App\Entity\Feed;
use App\Entity\User;
use App\Entity\WeeklyDigest;
use App\Tests\Integration\DatabaseTestCase;

use function count;

use DateTimeImmutable;

use function in_array;

final class ArticleSelectorTest extends DatabaseTestCase
{
    private const string MONDAY = '2026-12-21';

    private User $owner;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = new User()->setEmail('selector@example.test')->setPassword('hash');
        $this->owner->setPlan('team', new DateTimeImmutable('+1 month'));
        $this->category = new Category()->setOwner($this->owner)->setName('Sources')->setSlug('sources');
        $this->entityManager->persist($this->owner);
        $this->entityManager->persist($this->category);
    }

    public function testEverySourceGetsOneArticleBeforeAnyGetsTwo(): void
    {
        foreach (['A' => 4, 'B' => 1, 'C' => 3] as $title => $articles) {
            $this->source($title, $articles);
        }
        $this->assertSame(['A', 'B', 'C', 'A', 'C'], $this->sourcesOf($this->select(new WeeklyDigest($this->owner, self::MONDAY, cutoffAt: new DateTimeImmutable(self::MONDAY.' 08:00:00')))));
    }

    public function testTwentySourcesAreAllQuotedWithinThreeWeeks(): void
    {
        $feeds = [];
        for ($i = 1; $i <= 20; ++$i) {
            $feeds[] = $this->source('Source '.$i, 2);
        }
        $quoted = [];
        for ($week = 0; $week < 3; ++$week) {
            $selected = $this->sourcesOf($this->select(new WeeklyDigest($this->owner, self::MONDAY, cutoffAt: new DateTimeImmutable(self::MONDAY.' 08:00:00'))));
            $this->assertCount(8, array_unique($selected));
            foreach ($feeds as $feed) {
                if (in_array($feed->getTitle(), $selected, true)) {
                    $feed->setLastDigestAt(new DateTimeImmutable('2026-12-21')->modify('+'.$week.' weeks'));
                }
            }
            $this->entityManager->flush();
            $quoted = [...$quoted, ...$selected];
        }
        $this->assertCount(20, array_unique($quoted));
    }

    public function testArticlesQuotedInAnyOtherEditionAreNotRepeated(): void
    {
        $this->source('A', 2);
        // A first digest requested the same Monday, before the weekly one.
        $first = new WeeklyDigest($this->owner, self::MONDAY, WeeklyDigest::KIND_FIRST);
        $first->complete([['title' => 'A 1', 'url' => 'https://example.com/A/1', 'source' => 'A', 'summary' => '']]);
        $this->entityManager->persist($first);
        $this->entityManager->flush();

        $selected = $this->select(new WeeklyDigest($this->owner, self::MONDAY, cutoffAt: new DateTimeImmutable(self::MONDAY.' 08:00:00')));
        $this->assertSame(['https://example.com/A/2'], array_column($selected, 'url'));
    }

    public function testWeeklyWindowIsSevenDaysAndFirstWindowIsThirty(): void
    {
        $this->source('Recent', 1, new DateTimeImmutable('-2 hours'));
        $this->source('Three weeks', 1, new DateTimeImmutable('-21 days'));
        $this->source('Two months', 1, new DateTimeImmutable('-60 days'));

        $first = $this->select(new WeeklyDigest($this->owner, new DateTimeImmutable()->format('Y-m-d'), WeeklyDigest::KIND_FIRST));
        $this->assertSame(['Recent', 'Three weeks'], $this->sourcesOf($first));
        $weekly = $this->select(new WeeklyDigest($this->owner, new DateTimeImmutable('+1 day')->format('Y-m-d'), cutoffAt: new DateTimeImmutable('+1 day')));
        $this->assertSame(['Recent'], $this->sourcesOf($weekly));
    }

    public function testALongerWaitThanAWeekLosesNoArticle(): void
    {
        $end = new DateTimeImmutable(self::MONDAY.' 08:00:00');
        $this->source('Early', 1, $end->modify('-8 days'));
        $edition = new WeeklyDigest($this->owner, self::MONDAY, cutoffAt: $end);
        $this->assertSame([], $this->select($edition));

        $previous = $end->modify('-9 days');
        $this->entityManager->persist(new WeeklyDigest($this->owner, $previous->format('Y-m-d'), cutoffAt: $previous));
        $this->entityManager->flush();
        $this->assertSame(['Early'], $this->sourcesOf($this->select($edition)));
    }

    public function testAnArticleReadJustAfterTheLastEmailIsNotLost(): void
    {
        $this->source('Late', 1, new DateTimeImmutable('-7 days -3 hours'));
        $this->source('Older', 1, new DateTimeImmutable('-9 days'));
        $this->entityManager->getConnection()->executeStatement("UPDATE article SET created_at = NOW() - INTERVAL '1 day'");
        $this->entityManager->clear();
        $owner = $this->entityManager->find(User::class, $this->owner->getId());
        $this->assertInstanceOf(User::class, $owner);

        $weekly = $this->select(new WeeklyDigest($owner, new DateTimeImmutable()->format('Y-m-d'), cutoffAt: new DateTimeImmutable()));
        $this->assertSame(['Late'], $this->sourcesOf($weekly));
    }

    public function testTheMostRecentlyPublishedArticleRepresentsItsSource(): void
    {
        $feed = $this->source('A', 3);
        $this->entityManager->getConnection()->executeStatement("UPDATE article SET published_at = '2026-12-20 12:00:00' WHERE guid = '3'");
        $this->entityManager->refresh($feed);
        $this->assertSame('A 3', $this->select(new WeeklyDigest($this->owner, self::MONDAY, cutoffAt: new DateTimeImmutable(self::MONDAY.' 08:00:00')))[0]->title);
    }

    public function testTheReaderSeesTheRealTitleAndOnlyThePromptIsAnonymized(): void
    {
        $this->source('A', 1);
        $this->entityManager->getConnection()->executeStatement("UPDATE article SET title = '<b>Quoting</b> Boris Cherny', author = 'Boris Cherny', summary = 'Boris Cherny wrote this.'");
        $this->entityManager->clear();
        $owner = $this->entityManager->find(User::class, $this->owner->getId());
        $this->assertInstanceOf(User::class, $owner);
        $article = $this->select(new WeeklyDigest($owner, self::MONDAY, cutoffAt: new DateTimeImmutable(self::MONDAY.' 08:00:00')))[0];
        $this->assertSame('Quoting Boris Cherny', $article->title);
        $this->assertStringNotContainsString('Cherny', $article->promptTitle.$article->promptText);
    }

    public function testTheMostUsefulArticlesWinWithinTheLimitOfTheirSource(): void
    {
        foreach (['A' => 3, 'B' => 1, 'C' => 1] as $title => $articles) {
            $this->source($title, $articles);
        }
        $selector = self::getContainer()->get(ArticleSelector::class);
        $candidates = $selector->candidates(new WeeklyDigest($this->owner, self::MONDAY, cutoffAt: new DateTimeImmutable(self::MONDAY.' 08:00:00')));
        $scores = array_map(static fn (SelectedArticle $article): float => ['A' => 2.0, 'B' => 0.0, 'C' => 3.0][$article->source], $candidates);

        $this->assertCount(5, $candidates);
        $this->assertSame(['C', 'A', 'A', 'B'], $this->sourcesOf($selector->pick($candidates, $scores)[0]));
    }

    public function testAnOlderUsefulArticleBeatsNewerOnes(): void
    {
        $this->source('A', 10);
        $selector = self::getContainer()->get(ArticleSelector::class);
        $candidates = $selector->candidates(new WeeklyDigest($this->owner, self::MONDAY, cutoffAt: new DateTimeImmutable(self::MONDAY.' 08:00:00')));
        $scores = [...array_fill(0, 9, 0.5), 1.0];

        $this->assertSame([$candidates[9], $candidates[0]], $selector->pick($candidates, $scores)[0]);
    }

    public function testTheFullArticleIsReadInsteadOfItsTeaserAndCutToTheLimit(): void
    {
        $this->source('A', 1);
        $this->source('B', 1);
        $html = '<style>p{color:red}</style><p>Jane Doe measured it.</p><p>'.str_repeat('Long fact. ', 1000).'</p>';
        $this->entityManager->getConnection()->executeStatement("UPDATE article SET content = :html, author = 'Jane Doe' WHERE title = 'A 1'", ['html' => $html]);
        $this->entityManager->getConnection()->executeStatement("UPDATE article SET content = '<p>Short</p>' WHERE title = 'B 1'");
        $this->entityManager->clear();
        $owner = $this->entityManager->find(User::class, $this->owner->getId());
        $this->assertInstanceOf(User::class, $owner);
        [$full, $teaser] = $this->select(new WeeklyDigest($owner, self::MONDAY, cutoffAt: new DateTimeImmutable(self::MONDAY.' 08:00:00')));

        $this->assertStringContainsString('measured it. Long fact.', $full->promptText);
        $this->assertStringNotContainsString('Jane', $full->promptText);
        $this->assertStringNotContainsString('color', $full->promptText);
        $this->assertSame(2000, mb_strlen($full->promptText));
        $this->assertSame('Some facts about B', $teaser->promptText);
    }

    private function source(string $title, int $articles, ?DateTimeImmutable $date = null): Feed
    {
        $date ??= new DateTimeImmutable(self::MONDAY.' 07:00:00')->modify('-2 days');
        $feed = new Feed()->setOwner($this->owner)->setCategory($this->category)->setTitle($title)->setUrl('https://example.com/'.rawurlencode($title));
        $this->entityManager->persist($feed);
        $ids = [];
        for ($i = $articles; $i > 0; --$i) {
            $article = new Article()->setFeed($feed)->setGuid((string) $i)->setTitle($title.' '.$i)->setUrl($feed->getUrl().'/'.$i)->setSummary('Some facts about '.$title);
            $this->entityManager->persist($article);
            $ids[] = $article->getId()->toRfc4122();
        }
        $this->entityManager->flush();
        $this->assertCount($articles, $ids);
        foreach ($ids as $id) {
            $this->entityManager->getConnection()->executeStatement('UPDATE article SET created_at = :date, published_at = :date WHERE id = :id', ['date' => $date->format('Y-m-d H:i:s'), 'id' => $id]);
        }

        return $feed;
    }

    /** @return list<SelectedArticle> */
    private function select(WeeklyDigest $digest): array
    {
        $selector = self::getContainer()->get(ArticleSelector::class);

        return $selector->pick($selector->candidates($digest), [])[0];
    }

    /** @param list<SelectedArticle> $articles
     * @return list<string>
     */
    private function sourcesOf(array $articles): array
    {
        $this->assertLessThanOrEqual(8, count($articles));

        return array_map(static fn (SelectedArticle $article): string => $article->source, $articles);
    }
}
