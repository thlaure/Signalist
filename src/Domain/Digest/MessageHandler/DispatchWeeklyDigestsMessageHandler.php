<?php

declare(strict_types=1);

namespace App\Domain\Digest\MessageHandler;

use App\Domain\Digest\Message\DispatchWeeklyDigestsMessage;
use App\Domain\Digest\Message\GenerateWeeklyDigestMessage;
use App\Domain\Digest\Port\DigestIntelligenceInterface;
use App\Domain\Feed\Message\CrawlFeedMessage;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Entity\Feed;
use App\Entity\Organization;
use App\Entity\User;
use App\Entity\WeeklyDigest;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;

use function is_string;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

#[AsMessageHandler]
final readonly class DispatchWeeklyDigestsMessageHandler
{
    private const string LEASE = '-15 minutes';

    /** Longer than a normal wait in the queue, so a slow worker does not find the same source queued every minute. */
    private const string CRAWL_LEASE = '-30 minutes';

    private const string CRAWL_INTERVAL = '-6 hours';

    /** After that, the next edition is there. */
    private const string EXPIRY = '-7 days';

    public function __construct(private EntityManagerInterface $em, private MessageBusInterface $bus, private ConsentPolicy $consent, private DigestIntelligenceInterface $ai)
    {
    }

    public function __invoke(DispatchWeeklyDigestsMessage $message): void
    {
        $now = new DateTimeImmutable();
        $this->queueDueEditions($now);
        $connection = $this->em->getConnection();
        // Never blindly retry an interrupted SMTP send: its delivery may already have happened.
        $connection->executeStatement("UPDATE weekly_digest SET status = 'uncertain' WHERE status = 'sending' AND updated_at < :cutoff", ['cutoff' => $now->modify('-10 minutes')->format('Y-m-d H:i:s')]);
        // Unfinished editions of an earlier week are never delivered late, e.g. once inference gets configured.
        $connection->executeStatement(
            "UPDATE weekly_digest SET status = 'skipped', updated_at = :now WHERE (CASE WHEN kind = :first THEN period < :expiryDay ELSE cutoff_at <= :expiry END) AND status IN ('queued', 'generating', 'setup_pending', 'ready', 'selection_required')",
            ['now' => $now->format('Y-m-d H:i:s'), 'first' => WeeklyDigest::KIND_FIRST, 'expiryDay' => $now->modify(self::EXPIRY)->format('Y-m-d'), 'expiry' => $now->modify(self::EXPIRY)->format('Y-m-d H:i:s')],
        );
        // The lease queues each digest at most once per window: slow workers cannot pile up duplicate
        // messages, and a failed generation waits for the next window before using another attempt.
        $states = $this->ai->configured() ? "'queued', 'ready', 'generating', 'setup_pending'" : "'queued', 'ready'";
        $ids = $connection->fetchFirstColumn(
            'UPDATE weekly_digest SET dispatched_at = :now WHERE id IN (SELECT id FROM weekly_digest WHERE status IN ('.$states.') AND (dispatched_at IS NULL OR dispatched_at < :leaseBefore) ORDER BY id LIMIT 100 FOR UPDATE SKIP LOCKED) RETURNING id',
            ['now' => $now->format('Y-m-d H:i:s'), 'leaseBefore' => $now->modify(self::LEASE)->format('Y-m-d H:i:s')],
        );
        foreach ($ids as $id) {
            if (is_string($id)) {
                $this->bus->dispatch(new GenerateWeeklyDigestMessage($id));
            }
        }
        $this->dispatchCrawls($now);
    }

    /** The moment of each person and team is moved to their next one, whether or not they get an email this time. */
    private function queueDueEditions(DateTimeImmutable $now): void
    {
        foreach ([User::class, Organization::class] as $class) {
            $due = $this->em->createQuery('SELECT s FROM '.$class.' s WHERE s.nextDigestAt <= :now')->setParameter('now', $now)->toIterable();
            foreach ($due as $scope) {
                if (!$scope instanceof User && !$scope instanceof Organization) {
                    continue;
                }
                // After a long stop, only the latest edition is worth sending.
                $cutoff = $scope->getSchedule()->lastRun($now);

                // Without a source before the cutoff there is nothing to read: no edition, not even an empty one.
                if ($this->hasSource($scope, $cutoff)) {
                    $this->queueFor($scope, $cutoff);
                }
                $this->moveToNextRun($scope, $now);
            }
        }
    }

    private function hasSource(User|Organization $scope, DateTimeImmutable $cutoff): bool
    {
        $condition = $scope instanceof Organization ? 'f.organization = :scope' : 'f.owner = :scope AND f.organization IS NULL';

        return 0 < (int) $this->em->createQuery('SELECT COUNT(f.id) FROM '.Feed::class.' f WHERE '.$condition.' AND f.source = :source AND f.status != :paused AND f.createdAt <= :cutoff')
            ->setParameter('scope', $scope)->setParameter('source', 'rss')->setParameter('paused', Feed::STATUS_PAUSED)->setParameter('cutoff', $cutoff->setTimezone(new DateTimeZone('UTC')))->getSingleScalarResult();
    }

    private function queueFor(User|Organization $scope, DateTimeImmutable $cutoff): void
    {
        if ($scope instanceof User) {
            $this->queue($scope, null, $cutoff);

            return;
        }
        foreach ($scope->getMembers() as $member) {
            if ($member->getJoinedAt() <= $cutoff) {
                $this->queue($member->getUser(), $scope, $cutoff);
            }
        }
    }

    /** The unique keys on owner, team, kind and period make the durable outbox: a tick can run twice safely. */
    private function queue(User $owner, ?Organization $team, DateTimeImmutable $cutoff): void
    {
        if (!$owner->isEmailVerified() || !$this->consent->allowsDigest($owner, $cutoff)) {
            return;
        }
        $this->em->getConnection()->executeStatement('INSERT INTO weekly_digest (id, owner_id, organization_id, kind, period, cutoff_at, status, attempts, items, updated_at) VALUES (:id, :owner, :team, :kind, :period, :cutoff, :status, 0, :items, :now) ON CONFLICT DO NOTHING', [
            'id' => Uuid::v7()->toRfc4122(), 'owner' => $owner->getId()->toRfc4122(), 'team' => $team?->getId()->toRfc4122(), 'kind' => WeeklyDigest::KIND_WEEKLY, 'period' => $cutoff->format('Y-m-d'), 'cutoff' => $cutoff->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'), 'status' => 'queued', 'items' => '[]', 'now' => new DateTimeImmutable()->format('Y-m-d H:i:s'),
        ]);
    }

    /** Only if nobody chose another moment meanwhile. */
    private function moveToNextRun(User|Organization $scope, DateTimeImmutable $now): void
    {
        $this->em->getConnection()->executeStatement('UPDATE '.($scope instanceof Organization ? 'organization' : '"user"').' SET next_digest_at = :next WHERE id = :id AND next_digest_at = :current', [
            'next' => $scope->getSchedule()->nextRun($now)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            'id' => $scope->getId()->toRfc4122(),
            'current' => $scope->getNextDigestAt()->format('Y-m-d H:i:s'),
        ]);
    }

    /** Refresh RSS throughout the week; error feeds wait for the next pass too. */
    private function dispatchCrawls(DateTimeImmutable $now): void
    {
        $ids = $this->em->getConnection()->fetchFirstColumn(
            "UPDATE feed SET crawl_dispatched_at = :now WHERE id IN (SELECT id FROM feed WHERE source = 'rss' AND status != :paused AND (last_fetched_at IS NULL OR last_fetched_at < :fetchedBefore) AND (crawl_dispatched_at IS NULL OR crawl_dispatched_at < :leaseBefore) ORDER BY crawl_dispatched_at ASC NULLS FIRST, id LIMIT 100 FOR UPDATE SKIP LOCKED) RETURNING id",
            ['now' => $now->format('Y-m-d H:i:s'), 'paused' => Feed::STATUS_PAUSED, 'fetchedBefore' => $now->modify(self::CRAWL_INTERVAL)->format('Y-m-d H:i:s'), 'leaseBefore' => $now->modify(self::CRAWL_LEASE)->format('Y-m-d H:i:s')],
        );
        foreach ($ids as $id) {
            if (is_string($id)) {
                $this->bus->dispatch(new CrawlFeedMessage($id));
            }
        }
    }
}
