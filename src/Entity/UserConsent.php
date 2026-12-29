<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Index(columns: ['user_id', 'purpose', 'created_at'])]
final class UserConsent
{
    public const array PURPOSES = ['external_ai', 'newsletter'];

    /** Change this date with the texts of the two switches (settings.external_aiHelp, settings.newsletterHelp). */
    public const string TEXT_VERSION = '2026-12-30';

    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    /** Which texts the person read. Null for older choices. */
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $textVersion = self::TEXT_VERSION;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(length: 30)]
        private string $purpose,
        #[ORM\Column]
        private bool $granted,
    ) {
        $this->id = Uuid::v7();
        $this->createdAt = new DateTimeImmutable();
    }

    public function getPurpose(): string
    {
        return $this->purpose;
    }

    public function isGranted(): bool
    {
        return $this->granted;
    }

    public function getTextVersion(): ?string
    {
        return $this->textVersion;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
