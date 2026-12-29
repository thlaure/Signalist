<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/** An issue of the GitHub repository, opened from the app or on GitHub. GitHub is the reference, the votes live here. */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_ticket_number', columns: ['number'])]
#[ORM\Index(name: 'idx_ticket_author', columns: ['author_id'])]
final class Ticket
{
    public const string BUG = 'bug';

    public const string IDEA = 'idea';

    #[ORM\Id] #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    /** Null until GitHub has it. */
    #[ORM\Column(nullable: true)]
    private ?int $number = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $url = null;

    #[ORM\Column]
    private bool $isOpen = true;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $publishedAt = null;

    public function __construct(
        #[ORM\Column(length: 10)] private string $kind,
        #[ORM\Column(length: 255)] private string $title,
        /** Emptied once GitHub has it. */
        #[ORM\Column(type: Types::TEXT)] private string $body = '',
        #[ORM\ManyToOne(targetEntity: User::class)] #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')] private ?User $author = null,
    ) {
        $this->id = Uuid::v7();
        $this->createdAt = new DateTimeImmutable();
    }

    public function publish(int $number, string $url): void
    {
        $this->number = $number;
        $this->url = $url;
        $this->publishedAt = new DateTimeImmutable();
        $this->body = '';
    }

    /** What GitHub says now. */
    public function follow(string $kind, string $title): void
    {
        $this->kind = $kind;
        $this->title = mb_substr($title, 0, 255);
        $this->isOpen = true;
    }

    public function close(): void
    {
        $this->isOpen = false;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getNumber(): ?int
    {
        return $this->number;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function isOpen(): bool
    {
        return $this->isOpen;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getAuthor(): ?User
    {
        return $this->author;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPublishedAt(): ?DateTimeImmutable
    {
        return $this->publishedAt;
    }
}
