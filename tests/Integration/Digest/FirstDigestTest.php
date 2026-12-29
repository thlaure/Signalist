<?php

declare(strict_types=1);

namespace App\Tests\Integration\Digest;

use App\Domain\Digest\Exception\FirstDigestUnavailableException;
use App\Domain\Digest\Handler\RequestFirstDigestHandler;
use App\Domain\Digest\Message\DispatchWeeklyDigestsMessage;
use App\Domain\Digest\Message\GenerateWeeklyDigestMessage;
use App\Domain\Digest\MessageHandler\DispatchWeeklyDigestsMessageHandler;
use App\Domain\Digest\MessageHandler\GenerateWeeklyDigestMessageHandler;
use App\Domain\Digest\Service\FirstDigestPolicy;
use App\Entity\Category;
use App\Entity\Feed;
use App\Entity\User;
use App\Entity\UserConsent;
use App\Entity\WeeklyDigest;
use App\Infrastructure\Exception\ProblemException;
use App\Tests\Integration\DatabaseTestCase;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class FirstDigestTest extends DatabaseTestCase
{
    private User $owner;

    private Feed $feed;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = new User()->setEmail('first@example.test')->setPassword('hash')->setEmailVerifiedAt(new DateTimeImmutable());
        $category = new Category()->setOwner($this->owner)->setName('Sources')->setSlug('sources');
        $this->feed = new Feed()->setOwner($this->owner)->setCategory($category)->setUrl('https://example.com/rss')->setTitle('Source')->setLastFetchedAt(new DateTimeImmutable());
        $this->persist($this->owner, $category, $this->feed, new UserConsent($this->owner, 'newsletter', true), new UserConsent($this->owner, 'external_ai', true));
    }

    public function testRequestQueuesOneFirstDigest(): void
    {
        $this->assertTrue($this->policy()->allows($this->owner));
        $digest = $this->request();
        $this->assertSame(['first', 'queued'], [$digest->getKind(), $digest->getStatus()]);
        $this->assertSame([$digest->getId()->toRfc4122()], $this->queuedDigests());
        $this->assertFalse($this->policy()->allows($this->owner));

        $this->expectException(FirstDigestUnavailableException::class);
        $this->request();
    }

    public function testSimultaneousRequestsWaitForEachOther(): void
    {
        $connection = $this->entityManager->getConnection();
        $other = DriverManager::getConnection($connection->getParams());
        $other->beginTransaction();
        $other->executeStatement('SELECT id FROM "user" WHERE id = :id FOR UPDATE', ['id' => $this->owner->getId()->toRfc4122()]);
        $connection->executeStatement("SET lock_timeout = '100ms'");

        try {
            $this->request();
            $this->fail('The request must wait for the lock held by the other one.');
        } catch (DriverException $exception) {
            $this->assertStringContainsString('lock timeout', $exception->getMessage());
        } finally {
            $other->rollBack();
            $other->close();
        }
    }

    /** @param Closure(self): void $change */
    #[DataProvider('refusals')]
    public function testRefusals(Closure $change, int $status, string $type): void
    {
        $change($this);
        $this->entityManager->flush();
        $refusal = $this->policy()->refusal($this->owner);
        $this->assertInstanceOf(ProblemException::class, $refusal);
        $this->assertSame([$status, 'https://signalist.app/problems/'.$type], [$refusal->status, $refusal->type]);
    }

    /** @return iterable<string, array{Closure(self): void, int, string}> */
    public static function refusals(): iterable
    {
        yield 'unverified' => [static function (self $test): void { $test->owner->setEmailVerifiedAt(null); }, 403, 'email-not-verified'];

        yield 'restricted' => [static function (self $test): void { $test->owner->setProcessingRestricted(true); }, 403, 'processing-restricted'];

        yield 'newsletter withdrawn' => [static function (self $test): void { $test->persist(new UserConsent($test->owner, 'newsletter', false)); }, 403, 'consent-required'];

        yield 'AI withdrawn' => [static function (self $test): void { $test->persist(new UserConsent($test->owner, 'external_ai', false)); }, 403, 'consent-required'];

        yield 'no source' => [static function (self $test): void { $test->entityManager->remove($test->feed); }, 409, 'no-active-source'];

        yield 'only paused sources' => [static function (self $test): void { $test->feed->setStatus(Feed::STATUS_PAUSED); }, 409, 'no-active-source'];

        yield 'one source not read' => [static function (self $test): void { $test->addFeed(); }, 409, 'source-not-read-yet'];

        yield 'too many sources' => [static function (self $test): void {
            for ($i = 0; $i < 10; ++$i) {
                $test->addFeed();
            }
        }, 409, 'source-selection-required'];

        yield 'weekly digest sent' => [static function (self $test): void {
            $digest = new WeeklyDigest($test->owner, '2026-12-14');
            $digest->sent();
            $test->persist($digest);
        }, 409, 'first-digest-already-exists'];
    }

    public function testASourceInErrorDoesNotBlock(): void
    {
        $this->addFeed()->setStatus(Feed::STATUS_ERROR);
        $this->entityManager->flush();
        $this->assertTrue($this->policy()->allows($this->owner));
    }

    public function testAnEmptyFirstDigestCanBeRequestedAgainWithoutPilingUp(): void
    {
        $digest = $this->request();
        self::getContainer()->get(GenerateWeeklyDigestMessageHandler::class)(new GenerateWeeklyDigestMessage($digest->getId()->toRfc4122()));
        $this->assertSame('empty', $digest->getStatus());
        $this->assertTrue($this->policy()->allows($this->owner));

        $again = $this->request();
        $this->assertTrue($again->getId()->equals($digest->getId()));
        $this->assertSame(['queued', 0], [$again->getStatus(), $again->getAttempts()]);
        $this->assertCount(2, $this->queuedDigests());
    }

    public function testAFailedFirstDigestCanBeRequestedAgain(): void
    {
        $digest = $this->request();
        $digest->setStatus('failed');
        $this->entityManager->flush();
        $this->assertTrue($this->policy()->allows($this->owner));

        $again = $this->request();
        $this->assertTrue($again->getId()->equals($digest->getId()));
        $this->assertSame(['queued', 0], [$again->getStatus(), $again->getAttempts()]);
    }

    public function testEditionsDoNotShareTheQueueOfAccountEmails(): void
    {
        $this->request();
        $async = self::getContainer()->get('messenger.transport.async');
        $this->assertInstanceOf(InMemoryTransport::class, $async);
        $this->assertCount(1, $this->queuedDigests());
        $this->assertSame([], $async->getSent());
    }

    public function testTheWeeklyDigestIsStillCreatedOnTheDayOfTheFirstOne(): void
    {
        $period = $this->owner->getSchedule()->lastRun(new DateTimeImmutable())->format('Y-m-d');
        $first = new WeeklyDigest($this->owner, $period, WeeklyDigest::KIND_FIRST);
        $first->sent();
        $this->persist($first);
        foreach (['"user"', 'user_consent', 'feed'] as $table) {
            $this->entityManager->getConnection()->executeStatement('UPDATE '.$table." SET created_at = '2020-01-01'");
        }
        $this->entityManager->getConnection()->executeStatement('UPDATE "user" SET next_digest_at = :due', ['due' => new DateTimeImmutable('-1 minute')->format('Y-m-d H:i:s')]);
        $this->entityManager->clear();
        $this->dispatch();
        $this->assertSame(1, $this->entityManager->getRepository(WeeklyDigest::class)->count(['kind' => 'weekly', 'period' => $period]));
        $this->assertSame(1, $this->entityManager->getRepository(WeeklyDigest::class)->count(['kind' => 'first', 'status' => 'sent']));
    }

    public function testDispatcherRetriesAFirstDigestAfterMondayAndOnlySkipsItWhenTooOld(): void
    {
        $digest = $this->request();
        $this->dispatch();
        $this->assertCount(1, $this->queuedDigests(), 'The lease of the request prevents a second message.');

        $this->age($digest, new DateTimeImmutable('-6 days'));
        $this->dispatch();
        $this->assertCount(2, $this->queuedDigests());

        $this->age($digest, new DateTimeImmutable('-8 days'));
        $this->dispatch();
        $this->entityManager->refresh($digest);
        $this->assertSame('skipped', $digest->getStatus());
        $this->assertCount(2, $this->queuedDigests());
    }

    private function age(WeeklyDigest $digest, DateTimeImmutable $date): void
    {
        $this->entityManager->getConnection()->executeStatement('UPDATE weekly_digest SET period = :period, dispatched_at = :date WHERE id = :id', [
            'period' => $date->format('Y-m-d'), 'date' => $date->format('Y-m-d H:i:s'), 'id' => $digest->getId()->toRfc4122(),
        ]);
    }

    private function addFeed(): Feed
    {
        $feed = new Feed()->setOwner($this->owner)->setCategory($this->feed->getCategory())->setUrl('https://example.com/'.uniqid())->setTitle('Extra');
        $this->persist($feed);

        return $feed;
    }

    private function persist(object ...$entities): void
    {
        foreach ($entities as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
    }

    private function request(): WeeklyDigest
    {
        return self::getContainer()->get(RequestFirstDigestHandler::class)($this->owner);
    }

    private function dispatch(): void
    {
        self::getContainer()->get(DispatchWeeklyDigestsMessageHandler::class)(new DispatchWeeklyDigestsMessage());
    }

    private function policy(): FirstDigestPolicy
    {
        return self::getContainer()->get(FirstDigestPolicy::class);
    }

    /** @return list<string> */
    private function queuedDigests(): array
    {
        $transport = self::getContainer()->get('messenger.transport.digest');
        $this->assertInstanceOf(InMemoryTransport::class, $transport);
        $ids = [];
        foreach ($transport->getSent() as $envelope) {
            $message = $envelope->getMessage();

            if ($message instanceof GenerateWeeklyDigestMessage) {
                $ids[] = $message->digestId;
            }
        }

        return $ids;
    }
}
