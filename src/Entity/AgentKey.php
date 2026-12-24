<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/** Lets one AI agent read what its owner can read, and nothing else. The key itself is never stored. */
#[ORM\Entity]
#[ORM\Index(name: 'idx_agent_key_owner', columns: ['owner_id'])]
#[ORM\UniqueConstraint(name: 'uniq_agent_key_token_hash', columns: ['token_hash'])]
final class AgentKey
{
    #[ORM\Id] #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(length: 64)]
    private string $tokenHash;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    #[ORM\Column]
    private DateTimeImmutable $expiresAt;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $lastUsedAt = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: User::class)] #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')] private User $owner,
        #[ORM\Column(length: 60)] private string $name,
        string $token,
    ) {
        $this->id = Uuid::v7();
        $this->tokenHash = self::hash($token);
        $this->createdAt = new DateTimeImmutable();
        $this->expiresAt = new DateTimeImmutable('+1 year');
    }

    /** A key is 256 random bits: a fast hash is enough, unlike for a password. */
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getExpiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function isExpired(): bool
    {
        return $this->expiresAt < new DateTimeImmutable();
    }

    public function getLastUsedAt(): ?DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }
}
