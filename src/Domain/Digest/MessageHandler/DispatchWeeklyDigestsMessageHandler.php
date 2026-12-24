<?php

declare(strict_types=1);

namespace App\Domain\Digest\MessageHandler;

use App\Domain\Digest\Message\DispatchWeeklyDigestsMessage;
use App\Domain\Digest\Message\GenerateWeeklyDigestMessage;
use App\Domain\Digest\Port\DigestIntelligenceInterface;
use App\Domain\Digest\Service\WeeklyPeriod;
use App\Domain\Feed\Message\CrawlFeedMessage;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Entity\Feed;
use App\Entity\Organization;
use App\Entity\OrganizationMember;
use App\Entity\User;
use App\Entity\WeeklyDigest;
use DateTimeImmutable;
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

    private const string CRAWL_INTERVAL = '-1 hour';

    /** A first digest belongs to no week: it only becomes too old to send. */
    private const string FIRST_DIGEST_EXPIRY = '-7 days';

    public function __construct(private EntityManagerInterface $em, private MessageBusInterface $bus, private WeeklyPeriod $period, private ConsentPolicy $consent, private DigestIntelligenceInterface $ai)
    {
    }

    public function __invoke(DispatchWeeklyDigestsMessage $message): void
    {
        $cutoff = $this->period->cutoff(new DateTimeImmutable());
        // Without a source before the cutoff there is nothing to read: no edition, not even an empty one.
        // People who already have this edition are skipped: this runs every minute.
        $owners = $this->em->createQuery('SELECT u FROM '.User::class.' u WHERE u.deletedAt IS NULL AND u.emailVerifiedAt IS NOT NULL AND u.processingRestricted = false AND u.createdAt <= :cutoff AND EXISTS (SELECT f.id FROM '.Feed::class.' f WHERE f.owner = u AND f.organization IS NULL AND f.source = :source AND f.status != :paused AND f.createdAt <= :cutoff) AND NOT EXISTS (SELECT d.id FROM '.WeeklyDigest::class.' d WHERE d.owner = u AND d.organization IS NULL AND d.kind = :kind AND d.period = :period)')
            ->setParameter('cutoff', $cutoff)->setParameter('source', 'rss')->setParameter('paused', Feed::STATUS_PAUSED)->setParameter('kind', WeeklyDigest::KIND_WEEKLY)->setParameter('period', $cutoff->format('Y-m-d'))->toIterable();
        // Unique keys on owner, team, kind and period make the durable outbox. Ticks can overlap safely.
        foreach ($owners as $owner) {
            if ($owner instanceof User) {
                $this->queue($owner, null, $cutoff);
            }
        }
        // The same rules for each member of a team that shares sources.
        $members = $this->em->createQuery('SELECT m, u, o FROM '.OrganizationMember::class.' m JOIN m.user u JOIN m.organization o WHERE u.deletedAt IS NULL AND u.emailVerifiedAt IS NOT NULL AND u.processingRestricted = false AND m.joinedAt <= :cutoff AND EXISTS (SELECT f.id FROM '.Feed::class.' f WHERE f.organization = o AND f.source = :source AND f.status != :paused AND f.createdAt <= :cutoff) AND NOT EXISTS (SELECT d.id FROM '.WeeklyDigest::class.' d WHERE d.owner = u AND d.organization = o AND d.kind = :kind AND d.period = :period)')
            ->setParameter('cutoff', $cutoff)->setParameter('source', 'rss')->setParameter('paused', Feed::STATUS_PAUSED)->setParameter('kind', WeeklyDigest::KIND_WEEKLY)->setParameter('period', $cutoff->format('Y-m-d'))->toIterable();
        foreach ($members as $member) {
            if ($member instanceof OrganizationMember) {
                $this->queue($member->getUser(), $member->getOrganization(), $cutoff);
            }
        }
        $connection = $this->em->getConnection();
        $now = new DateTimeImmutable();
        // Never blindly retry an interrupted SMTP send: its delivery may already have happened.
        $connection->executeStatement("UPDATE weekly_digest SET status = 'uncertain' WHERE status = 'sending' AND updated_at < :cutoff", ['cutoff' => $now->modify('-10 minutes')->format('Y-m-d H:i:s')]);
        // Unfinished editions of earlier weeks are never delivered late, e.g. once inference gets configured.
        $connection->executeStatement(
            "UPDATE weekly_digest SET status = 'skipped', updated_at = :now WHERE period < (CASE WHEN kind = :first THEN :firstExpiry ELSE :period END) AND status IN ('queued', 'generating', 'setup_pending', 'ready', 'selection_required')",
            ['now' => $now->format('Y-m-d H:i:s'), 'period' => $cutoff->format('Y-m-d'), 'first' => WeeklyDigest::KIND_FIRST, 'firstExpiry' => $now->modify(self::FIRST_DIGEST_EXPIRY)->format('Y-m-d')],
        );
        // The lease queues each digest at most once per window: slow workers cannot pile up duplicate
        // messages, and a failed generation waits for the next window before using another attempt.
        $states = $this->ai->configured() ? "'queued', 'ready', 'generating', 'setup_pending'" : "'queued', 'ready'";
        $ids = $connection->fetchFirstColumn(
            'UPDATE weekly_digest SET dispatched_at = :now WHERE id IN (SELECT id FROM weekly_digest WHERE (period = :period OR kind = :first) AND status IN ('.$states.') AND (dispatched_at IS NULL OR dispatched_at < :leaseBefore) ORDER BY id LIMIT 100 FOR UPDATE SKIP LOCKED) RETURNING id',
            ['now' => $now->format('Y-m-d H:i:s'), 'period' => $cutoff->format('Y-m-d'), 'first' => WeeklyDigest::KIND_FIRST, 'leaseBefore' => $now->modify(self::LEASE)->format('Y-m-d H:i:s')],
        );
        foreach ($ids as $id) {
            if (is_string($id)) {
                $this->bus->dispatch(new GenerateWeeklyDigestMessage($id));
            }
        }
        $this->dispatchCrawls($now);
    }

    private function queue(User $owner, ?Organization $team, DateTimeImmutable $cutoff): void
    {
        if (!$this->consent->allows($owner, 'newsletter', $cutoff) || !$this->consent->allows($owner, 'external_ai', $cutoff)) {
            return;
        }
        $this->em->getConnection()->executeStatement('INSERT INTO weekly_digest (id, owner_id, organization_id, kind, period, status, attempts, items, updated_at) VALUES (:id, :owner, :team, :kind, :period, :status, 0, :items, :now) ON CONFLICT DO NOTHING', [
            'id' => Uuid::v7()->toRfc4122(), 'owner' => $owner->getId()->toRfc4122(), 'team' => $team?->getId()->toRfc4122(), 'kind' => WeeklyDigest::KIND_WEEKLY, 'period' => $cutoff->format('Y-m-d'), 'status' => 'queued', 'items' => '[]', 'now' => new DateTimeImmutable()->format('Y-m-d H:i:s'),
        ]);
    }

    /** Refresh RSS throughout the week; error feeds retry on the next hourly pass. */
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
