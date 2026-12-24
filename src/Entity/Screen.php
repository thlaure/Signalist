<?php

declare(strict_types=1);

namespace App\Entity;

use function array_slice;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * A reading screen someone asked for in their own words, with the code an AI wrote for it.
 * A trial is only seen by its author. Once kept, it replaces the original screen for its author or its team.
 * The code never runs on the server. In the browser it runs in a sandboxed frame.
 */
#[ORM\Entity]
#[ORM\Index(name: 'idx_screen_owner', columns: ['owner_id'])]
#[ORM\Index(name: 'idx_screen_organization', columns: ['organization_id'])]
final class Screen
{
    public const string PENDING = 'pending';

    public const string TRIAL = 'trial';

    public const string FAILED = 'failed';

    public const string KEPT = 'kept';

    /** The first try, and one correction. */
    private const int MAX_ATTEMPTS = 2;

    /** Older requests are already in the code. They are only kept to remind the user. */
    private const int MAX_REQUESTS = 5;

    #[ORM\Id] #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(type: Types::TEXT)]
    private string $words;

    /** The code the request changes. Null for the original screen. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $base;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $code = null;

    #[ORM\Column(length: 300, nullable: true)]
    private ?string $error = null;

    #[ORM\Column(length: 20)]
    private string $status = self::PENDING;

    #[ORM\Column]
    private int $attempts = 0;

    #[ORM\Column]
    private DateTimeImmutable $requestedAt;

    public function __construct(
        /** Null once a team keeps the screen: it no longer depends on its author. */
        #[ORM\ManyToOne(targetEntity: User::class)] #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')] private ?User $owner,
        string $request,
        #[ORM\ManyToOne(targetEntity: Organization::class)] #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')] private ?Organization $organization = null,
        ?self $previous = null,
    ) {
        $this->id = Uuid::v7();
        $this->requestedAt = new DateTimeImmutable();
        $this->base = $previous?->code;
        $this->words = implode("\n", array_slice([...$previous?->getRequests() ?? [], $request], -self::MAX_REQUESTS));
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    /** @return non-empty-list<string> oldest first */
    public function getRequests(): array
    {
        return explode("\n", $this->words);
    }

    public function getRequest(): string
    {
        return array_last($this->getRequests());
    }

    public function getBase(): ?string
    {
        return $this->base;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    /** Why the last code did not run. */
    public function getError(): ?string
    {
        return $this->error;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    /** The AI answers within minutes. Past that, the request was lost on the way. */
    public function isLost(): bool
    {
        return self::PENDING === $this->status && $this->requestedAt < new DateTimeImmutable('-5 minutes');
    }

    public function drawn(string $code): void
    {
        ++$this->attempts;
        $this->code = $code;
        $this->error = null;
        $this->status = self::TRIAL;
    }

    /** @return bool true when the AI gets another try */
    public function broken(string $error): bool
    {
        $canRetry = $this->attempts < self::MAX_ATTEMPTS;
        $this->error = mb_substr($error, 0, 300);
        $this->status = $canRetry ? self::PENDING : self::FAILED;
        $this->requestedAt = new DateTimeImmutable();

        return $canRetry;
    }

    public function failed(): void
    {
        $this->status = self::FAILED;
    }

    public function keep(): void
    {
        $this->status = self::KEPT;

        if ($this->organization instanceof Organization) {
            $this->owner = null;
        }
    }
}
