<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function in_array;

use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Index(name: 'idx_digest_organization', columns: ['organization_id'])]
#[ORM\UniqueConstraint(name: 'uniq_digest_owner_kind_period', columns: ['owner_id', 'kind', 'period'], options: ['where' => 'organization_id IS NULL'])]
#[ORM\UniqueConstraint(name: 'uniq_digest_organization_owner_kind_period', columns: ['organization_id', 'owner_id', 'kind', 'period'], options: ['where' => 'organization_id IS NOT NULL'])]
final class WeeklyDigest
{
    /** Sent every Monday. Its period is that Monday. */
    public const string KIND_WEEKLY = 'weekly';

    /** Requested once by a new user. Its period is the day of the request, which may also be a Monday. */
    public const string KIND_FIRST = 'first';

    #[ORM\Id] #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(length: 20)]
    private string $status = 'queued';

    #[ORM\Column]
    private int $attempts = 0;

    /** @var list<array{title: string, url: string, source: string, summary: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $items = [];

    /** @var list<string> addresses of the articles its owner has read */
    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    private array $readUrls = [];

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $sentAt = null;

    /** Lease written when the digest is queued; the dispatcher re-queues it only after it expires. */
    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $dispatchedAt = null;

    #[ORM\Column]
    private DateTimeImmutable $updatedAt;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: User::class)] #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')] private User $owner,
        #[ORM\Column(length: 10)] private string $period,
        #[ORM\Column(length: 10, options: ['default' => self::KIND_WEEKLY])] private string $kind = self::KIND_WEEKLY,
        /** Set on team editions: every member owns one, with the same articles and summaries. */
        #[ORM\ManyToOne(targetEntity: Organization::class)] #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')] private ?Organization $organization = null,
    ) {
        $this->id = Uuid::v7();
        $this->updatedAt = new DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getOrganization(): ?Organization
    {
        return $this->organization;
    }

    /** Whose sources this edition reads. */
    public function getScope(): User|Organization
    {
        return $this->organization ?? $this->owner;
    }

    public function getPeriod(): string
    {
        return $this->period;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function isFirst(): bool
    {
        return self::KIND_FIRST === $this->kind;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getDispatchedAt(): ?DateTimeImmutable
    {
        return $this->dispatchedAt;
    }

    public function getSentAt(): ?DateTimeImmutable
    {
        return $this->sentAt;
    }

    /** @return list<array{title: string, url: string, source: string, summary: string}> */
    public function getItems(): array
    {
        return $this->items;
    }

    /** Something is still being done: the page can wait for it. */
    public function isInProgress(): bool
    {
        return in_array($this->status, ['queued', 'generating', 'ready', 'sending'], true);
    }

    /** Finished, with something to read. */
    public function isReadable(): bool
    {
        return [] !== $this->items && !$this->isInProgress();
    }

    public function isRead(string $url): bool
    {
        return in_array($url, $this->readUrls, true);
    }

    /** @param ?string $url null for every article */
    public function markRead(?string $url, bool $isRead): void
    {
        $known = array_column($this->items, 'url');
        $urls = null === $url ? $known : array_values(array_intersect($known, [$url]));
        $others = array_values(array_diff($this->readUrls, $urls));
        $this->readUrls = $isRead ? [...$others, ...$urls] : $others;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
        $this->updatedAt = new DateTimeImmutable();
    }

    /** Start over an edition that was empty or failed. */
    public function restart(string $period): void
    {
        $this->period = $period;
        $this->attempts = 0;
        $this->setStatus('queued');
    }

    public function dispatched(): void
    {
        $this->dispatchedAt = new DateTimeImmutable();
    }

    public function attempt(): void
    {
        ++$this->attempts;
        $this->setStatus('generating');
    }

    /** @param list<array{title: string, url: string, source: string, summary: string}> $items */
    public function complete(array $items): void
    {
        $this->items = $items;
        $this->setStatus('ready');
    }

    public function sent(): void
    {
        $this->sentAt = new DateTimeImmutable();
        $this->setStatus('sent');
    }
}
