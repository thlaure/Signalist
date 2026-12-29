<?php

declare(strict_types=1);

namespace App\Tests\Integration\Digest;

use App\Domain\Digest\DTO\Reader;
use App\Domain\Digest\Handler\RequestFirstTeamDigestHandler;
use App\Domain\Digest\Message\DispatchWeeklyDigestsMessage;
use App\Domain\Digest\Message\GenerateWeeklyDigestMessage;
use App\Domain\Digest\MessageHandler\DispatchWeeklyDigestsMessageHandler;
use App\Domain\Digest\MessageHandler\GenerateWeeklyDigestMessageHandler;
use App\Domain\Digest\Port\DigestIntelligenceInterface;
use App\Domain\Digest\Service\ArticleSelector;
use App\Domain\Digest\Service\DigestEmailFactory;
use App\Domain\Digest\Service\DigestLimits;
use App\Domain\Digest\Service\ReaderFinder;
use App\Domain\Digest\Service\SourcePolicy;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Entity\Article;
use App\Entity\Category;
use App\Entity\Feed;
use App\Entity\Organization;
use App\Entity\OrganizationMember;
use App\Entity\User;
use App\Entity\UserConsent;
use App\Entity\WeeklyDigest;
use App\Infrastructure\Async\JobLock;
use App\Infrastructure\Exception\ProblemException;
use App\Tests\Integration\DatabaseTestCase;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\DriverManager;
use RuntimeException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class TeamDigestTest extends DatabaseTestCase
{
    private Organization $team;

    private User $ana;

    private User $bob;

    private Feed $feed;

    private string $period;

    private DateTimeImmutable $cutoff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->team = new Organization('Les Devs')->setLocale('fr');
        $this->cutoff = $this->team->getSchedule()->lastRun(new DateTimeImmutable())->setTimezone(new DateTimeZone('UTC'));
        $this->period = $this->cutoff->format('Y-m-d');
        $this->ana = $this->member('ana@example.test', 'admin')->setLocale('fr');
        $this->bob = $this->member('bob@example.test', 'curator');
        $category = new Category()->setOwner($this->ana)->setName('Sources')->setSlug('digest-sources')->setOrganization($this->team);
        $this->feed = new Feed()->setOwner($this->ana)->setCategory($category)->setUrl('https://example.com/rss')->setTitle('Source')->setLastFetchedAt(new DateTimeImmutable());
        $this->save($this->team, $category, $this->feed);
    }

    public function testEveryMemberGetsTheSameEditionWrittenOnce(): void
    {
        $this->article('one');
        [$first, $second] = [$this->edition($this->ana), $this->edition($this->bob)];
        $ai = $this->createMock(DigestIntelligenceInterface::class);
        $ai->method('configured')->willReturn(true);
        $ai->expects($this->once())->method('summarize')->with($this->anything(), 'fr')->willReturn(['Un résumé.']);
        $sent = [];
        $handler = $this->generator($ai, $sent);
        $handler(new GenerateWeeklyDigestMessage($first->getId()->toRfc4122()));
        $handler(new GenerateWeeklyDigestMessage($second->getId()->toRfc4122()));

        $this->assertSame(['sent', 'sent'], [$first->getStatus(), $second->getStatus()]);
        $this->assertSame($first->getItems(), $second->getItems());
        $this->assertSame(['ana@example.test', 'bob@example.test'], array_map(static fn (Email $email): string => $email->getTo()[0]->getAddress(), $sent));
        $this->assertStringStartsWith('[Les Devs] ', (string) $sent[0]->getSubject());
        $this->assertStringContainsString('Les Devs : les articles de la semaine', (string) $sent[0]->getTextBody());
        $this->assertStringContainsString('Les Devs: this week’s articles', (string) $sent[1]->getTextBody());
    }

    public function testTheOpinionsOfTheMembersAddUpAndTheLeftOutArticlesAreShared(): void
    {
        $this->team->setReadingGoal('Trams');
        $past = [];
        foreach ([$this->ana, $this->bob] as $member) {
            $past[] = $edition = new WeeklyDigest($member, new DateTimeImmutable('-10 days')->format('Y-m-d'), organization: $this->team);
            $edition->complete(array_map(static fn (string $slug): array => ['title' => 'Past '.$slug, 'url' => 'https://example.com/past-'.$slug, 'source' => 'Source', 'summary' => ''], ['a', 'b', 'c']));
            $edition->rate('https://example.com/past-a', true);
            $edition->rate('https://example.com/past-b', $member === $this->ana);
        }
        $past[1]->rate('https://example.com/past-c', false);
        // What a member says about their own emails is not for the team.
        $own = new WeeklyDigest($this->ana, new DateTimeImmutable('-10 days')->format('Y-m-d'));
        $own->complete([['title' => 'Private', 'url' => 'https://example.com/private', 'source' => 'Other', 'summary' => '']]);
        $own->rate('https://example.com/private', true);
        // Nor what somebody said who has left, paused their account or refuses the AI.
        $gone = new User()->setEmail('gone@example.test')->setPassword('hash')->setEmailVerifiedAt(new DateTimeImmutable());
        $this->save($gone, new UserConsent($gone, 'external_ai', true));
        foreach ([$gone, $this->member('paused@example.test', 'reader')->setProcessingRestricted(true), $this->member('refuses@example.test', 'reader', false)] as $silent) {
            $past[] = $edition = new WeeklyDigest($silent, new DateTimeImmutable('-10 days')->format('Y-m-d'), organization: $this->team);
            $edition->complete($past[0]->getItems());
            $edition->rate('https://example.com/past-c', true);
        }
        $this->save(...$past, ...[$own]);
        array_map($this->article(...), ['one', 'two', 'three']);

        $ai = $this->createMock(DigestIntelligenceInterface::class);
        $ai->method('configured')->willReturn(true);
        $ai->expects($this->once())->method('rate')->willReturnCallback(function (array $articles, Reader $reader): array {
            $this->assertSame(get_object_vars(new Reader(['Source'], 'Trams', ['Past a'], ['Past c'], ['Source' => 1 / 9])), get_object_vars($reader));

            return [0.0, 1.0, 2.0];
        });
        $ai->method('summarize')->willReturn(['Un.', 'Deux.']);
        $sent = [];
        $handler = $this->generator($ai, $sent);
        $editions = [$this->edition($this->ana), $this->edition($this->bob)];
        foreach ($editions as $edition) {
            $handler(new GenerateWeeklyDigestMessage($edition->getId()->toRfc4122()));
        }
        $this->assertCount(1, $editions[0]->getDiscarded());
        $this->assertSame($editions[0]->getDiscarded(), $editions[1]->getDiscarded());
    }

    public function testAMemberWhoLeftGetsNothing(): void
    {
        $this->article('one');
        $edition = $this->edition($this->bob);
        $this->entityManager->createQuery('DELETE FROM '.OrganizationMember::class.' m WHERE m.user = :bob')->setParameter('bob', $this->bob)->execute();
        $ai = $this->createMock(DigestIntelligenceInterface::class);
        $ai->expects($this->never())->method('summarize');
        $sent = [];
        $this->generator($ai, $sent)(new GenerateWeeklyDigestMessage($edition->getId()->toRfc4122()));
        $this->assertSame(['cancelled', []], [$edition->getStatus(), $sent]);
    }

    public function testACopyWaitsWhileAnotherOneIsBeingWritten(): void
    {
        $this->article('one');
        $edition = $this->edition($this->ana);
        $lock = DriverManager::getConnection($this->entityManager->getConnection()->getParams());
        $key = 'team-digest-'.$this->team->getId()->toRfc4122().'-weekly-'.$this->period;
        $lock->fetchOne('SELECT pg_advisory_lock(hashtextextended(:key, 0))', ['key' => $key]);
        $ai = $this->createMock(DigestIntelligenceInterface::class);
        $ai->expects($this->never())->method('summarize');
        $sent = [];

        try {
            $this->generator($ai, $sent)(new GenerateWeeklyDigestMessage($edition->getId()->toRfc4122()));
        } finally {
            $lock->close();
        }
        $this->assertSame(['queued', []], [$edition->getStatus(), $sent]);
    }

    public function testPersonalAndTeamHistoriesAreSeparate(): void
    {
        $article = $this->article('one');
        $personal = new WeeklyDigest($this->ana, $this->period, cutoffAt: $this->cutoff);
        $personal->complete([['title' => 'x', 'url' => $article->getUrl(), 'source' => 's', 'summary' => 'x']]);
        $this->save($personal);
        $edition = $this->edition($this->ana);
        $this->assertCount(1, self::getContainer()->get(ArticleSelector::class)->candidates($edition));
        $this->assertCount(0, self::getContainer()->get(ArticleSelector::class)->candidates(new WeeklyDigest($this->bob, $this->period, cutoffAt: $this->cutoff)));
    }

    public function testTheDayOfTheTeamQueuesOneEditionForEachMemberWhoAgreed(): void
    {
        $newcomer = $this->member('late@example.test', 'curator');
        $this->member('silent@example.test', 'curator', consents: false);
        $this->entityManager->flush();
        $connection = $this->entityManager->getConnection();
        $old = ['old' => new DateTimeImmutable('-3 weeks')->format('Y-m-d H:i:s')];
        foreach (['"user"', 'feed', 'user_consent'] as $table) {
            $connection->executeStatement('UPDATE '.$table.' SET created_at = :old', $old);
        }
        $connection->executeStatement('UPDATE organization_member SET joined_at = :old WHERE user_id != :late', [...$old, 'late' => $newcomer->getId()->toRfc4122()]);
        $connection->executeStatement('UPDATE organization SET next_digest_at = :due', ['due' => new DateTimeImmutable('-1 minute')->format('Y-m-d H:i:s')]);
        // The consents and members in memory still carry today's dates.
        $this->entityManager->clear();
        $dispatcher = self::getContainer()->get(DispatchWeeklyDigestsMessageHandler::class);
        $dispatcher(new DispatchWeeklyDigestsMessage());
        $dispatcher(new DispatchWeeklyDigestsMessage());

        $owners = $connection->fetchFirstColumn('SELECT u.email FROM weekly_digest d JOIN "user" u ON u.id = d.owner_id WHERE d.organization_id IS NOT NULL ORDER BY u.email');
        $this->assertSame(['ana@example.test', 'bob@example.test'], $owners);
        $this->assertSame([], $connection->fetchFirstColumn('SELECT id FROM weekly_digest WHERE organization_id IS NULL'), 'Team sources do not feed personal editions.');
    }

    public function testAnEditionGetsAFewTriesNotEachOfItsCopies(): void
    {
        $this->article('one');
        $ai = $this->createMock(DigestIntelligenceInterface::class);
        $ai->method('configured')->willReturn(true);
        $ai->expects($this->exactly(3))->method('summarize')->willThrowException(new RuntimeException('down'));
        $sent = [];
        $handler = $this->generator($ai, $sent);
        $editions = [$this->edition($this->ana), $this->edition($this->bob)];
        foreach ([0, 1, 0, 1, 0] as $copy) {
            $handler(new GenerateWeeklyDigestMessage($editions[$copy]->getId()->toRfc4122()));
        }
        $this->assertSame(['failed', 'failed', []], [$editions[0]->getStatus(), $editions[1]->getStatus(), $sent]);
    }

    public function testTheFirstTeamDigestGoesToMembersWhoAgreed(): void
    {
        $this->member('silent@example.test', 'curator', consents: false);
        $this->feed->setLastFetchedAt(new DateTimeImmutable());
        $this->entityManager->flush();
        $this->entityManager->refresh($this->team);
        $request = self::getContainer()->get(RequestFirstTeamDigestHandler::class);
        $this->assertSame(2, $request($this->team));
        $editions = $this->entityManager->getRepository(WeeklyDigest::class)->findBy(['organization' => $this->team, 'kind' => WeeklyDigest::KIND_FIRST]);
        $this->assertCount(2, $editions);

        foreach ($editions as $edition) {
            $edition->setStatus('failed');
        }
        $this->entityManager->flush();
        $this->assertSame(2, $request($this->team), 'A failed first digest can be tried again.');
        $this->assertSame('queued', $editions[0]->getStatus());
        $this->assertSame(2, $this->entityManager->getRepository(WeeklyDigest::class)->count(['kind' => WeeklyDigest::KIND_FIRST]));
        $this->expectException(ProblemException::class);
        $request($this->team);
    }

    public function testTheTriesOfAMemberWhoStoppedDoNotCountForANewFirstDigest(): void
    {
        $request = self::getContainer()->get(RequestFirstTeamDigestHandler::class);
        $this->assertSame(2, $request($this->team));
        [$kept, $stopped] = $this->entityManager->getRepository(WeeklyDigest::class)->findBy(['organization' => $this->team, 'kind' => WeeklyDigest::KIND_FIRST]);
        $kept->setStatus('failed');
        $stopped->setStatus('failed');
        $consent = $this->entityManager->getRepository(UserConsent::class)->findOneBy(['user' => $stopped->getOwner(), 'purpose' => 'newsletter']);
        $this->assertInstanceOf(UserConsent::class, $consent);
        $this->entityManager->remove($consent);
        $this->entityManager->flush();

        $this->assertSame(1, $request($this->team));
        $this->assertSame([$kept], $this->entityManager->getRepository(WeeklyDigest::class)->findBy(['organization' => $this->team, 'kind' => WeeklyDigest::KIND_FIRST]));
    }

    private function member(string $email, string $role, bool $consents = true): User
    {
        $user = new User()->setEmail($email)->setPassword('hash')->setEmailVerifiedAt(new DateTimeImmutable());
        $this->entityManager->persist($user);
        $this->entityManager->persist($this->team);
        $this->entityManager->persist(new OrganizationMember($this->team, $user, $role));
        foreach ($consents ? ['newsletter', 'external_ai'] : [] as $purpose) {
            $this->entityManager->persist(new UserConsent($user, $purpose, true));
        }

        return $user;
    }

    private function edition(User $owner): WeeklyDigest
    {
        $digest = new WeeklyDigest($owner, $this->period, organization: $this->team, cutoffAt: $this->cutoff);
        $this->save($digest);

        return $digest;
    }

    private function article(string $guid): Article
    {
        $end = $this->cutoff;
        $article = new Article()->setGuid($guid)->setTitle('Titre '.$guid)->setUrl('https://example.com/'.$guid)->setContent('Un contenu assez long.')->setFeed($this->feed)->setPublishedAt($end->modify('-2 days'));
        $this->save($article);
        $this->entityManager->getConnection()->executeStatement('UPDATE article SET created_at = :date', ['date' => $end->modify('-1 day')->format('Y-m-d H:i:s')]);

        return $article;
    }

    /** @param list<Email> $sent */
    private function generator(DigestIntelligenceInterface $ai, array &$sent): GenerateWeeklyDigestMessageHandler
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(static function (mixed $email) use (&$sent): void {
            $sent[] = $email instanceof Email ? $email : throw new RuntimeException('Not an email.');
        });
        $container = self::getContainer();

        return new GenerateWeeklyDigestMessageHandler($this->entityManager, $container->get(JobLock::class), $container->get(SourcePolicy::class), $container->get(ConsentPolicy::class), $container->get(ArticleSelector::class), $container->get(ReaderFinder::class), $ai, new DigestLimits(), $container->get(DigestEmailFactory::class), $mailer);
    }

    private function save(object ...$entities): void
    {
        foreach ($entities as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
    }
}
