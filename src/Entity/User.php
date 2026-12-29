<?php

declare(strict_types=1);

namespace App\Entity;

use function assert;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: '`user`')]
#[ORM\UniqueConstraint(name: 'uniq_user_email', columns: ['email'])]
#[ORM\Index(name: 'idx_user_next_digest', columns: ['next_digest_at'])]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    use HasDeliverySchedule;
    use HasReadingGoal;

    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(length: 180)]
    private string $email;

    #[ORM\Column]
    private string $password;

    /** @var string[] */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $updatedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $emailVerifiedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $deletedAt = null;

    /** To the day: the last time the app, an agent or a link of an email was used. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private DateTimeImmutable $lastActiveAt;

    /** When the email that announces the deletion of an unused account left. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $inactivityWarnedAt = null;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $processingRestricted = false;

    #[ORM\Column(length: 100, options: ['default' => ''])]
    private string $displayName = '';

    #[ORM\Column(length: 20, options: ['default' => 'free'])]
    private string $plan = 'free';

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $paidUntil = null;

    /** Language of emails and digest summaries. */
    #[ORM\Column(length: 2, options: ['default' => 'en'])]
    private string $locale = 'en';

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new DateTimeImmutable();
        $this->updatedAt = new DateTimeImmutable();
        $this->lastActiveAt = $this->createdAt;
        $this->reschedule(new DeliverySchedule(), $this->createdAt);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): self
    {
        $this->email = $email;

        return $this;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): self
    {
        $this->locale = 'fr' === $locale ? 'fr' : 'en';

        return $this;
    }

    public function getUserIdentifier(): string
    {
        assert('' !== $this->email);

        return $this->email;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): self
    {
        $this->password = $password;

        return $this;
    }

    /** @return string[] */
    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    /** @param string[] $roles */
    public function setRoles(array $roles): self
    {
        $this->roles = $roles;

        return $this;
    }

    public function eraseCredentials(): void
    {
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(DateTimeImmutable $updatedAt): self
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    public function getLastActiveAt(): DateTimeImmutable
    {
        return $this->lastActiveAt;
    }

    public function getInactivityWarnedAt(): ?DateTimeImmutable
    {
        return $this->inactivityWarnedAt;
    }

    public function getEmailVerifiedAt(): ?DateTimeImmutable
    {
        return $this->emailVerifiedAt;
    }

    public function setEmailVerifiedAt(?DateTimeImmutable $emailVerifiedAt): self
    {
        $this->emailVerifiedAt = $emailVerifiedAt;

        return $this;
    }

    public function isEmailVerified(): bool
    {
        return $this->emailVerifiedAt instanceof DateTimeImmutable;
    }

    public function getDeletedAt(): ?DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function setDeletedAt(?DateTimeImmutable $deletedAt): self
    {
        $this->deletedAt = $deletedAt;

        return $this;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt instanceof DateTimeImmutable;
    }

    public function isProcessingRestricted(): bool
    {
        return $this->processingRestricted;
    }

    public function setProcessingRestricted(bool $restricted): self
    {
        $this->processingRestricted = $restricted;
        $this->updatedAt = new DateTimeImmutable();

        return $this;
    }

    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    public function getPlan(): string
    {
        return $this->paidUntil instanceof DateTimeImmutable && $this->paidUntil > new DateTimeImmutable() ? $this->plan : 'free';
    }

    public function setPlan(string $plan, ?DateTimeImmutable $paidUntil): void
    {
        $this->plan = $plan;
        $this->paidUntil = $paidUntil;
    }

    public function setDisplayName(string $name): self
    {
        $this->displayName = $name;
        $this->updatedAt = new DateTimeImmutable();

        return $this;
    }
}
