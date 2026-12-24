<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/** A change someone tries on their digest. The digest stays as it is until they keep the draft. */
#[ORM\Entity]
#[ORM\Index(name: 'idx_recipe_draft_owner', columns: ['owner_id'])]
#[ORM\Index(name: 'idx_recipe_draft_organization', columns: ['organization_id'])]
final class RecipeDraft
{
    public const string PENDING = 'pending';

    public const string READY = 'ready';

    /** The words matched no setting. */
    public const string NOT_UNDERSTOOD = 'not_understood';

    public const string FAILED = 'failed';

    #[ORM\Id] #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(length: 20)]
    private string $status = self::PENDING;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $recipe = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $preview = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: User::class)] #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')] private User $owner,
        #[ORM\Column(type: Types::TEXT)] private string $words,
        #[ORM\ManyToOne(targetEntity: Organization::class)] #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')] private ?Organization $organization = null,
    ) {
        $this->id = Uuid::v7();
        $this->createdAt = new DateTimeImmutable();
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

    public function getWords(): string
    {
        return $this->words;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return array<string, mixed>|null */
    public function getRecipe(): ?array
    {
        return $this->recipe;
    }

    /** @return array<string, mixed>|null */
    public function getPreview(): ?array
    {
        return $this->preview;
    }

    /**
     * @param array<string, mixed> $recipe
     * @param array<string, mixed> $preview
     */
    public function ready(array $recipe, array $preview): void
    {
        $this->recipe = $recipe;
        $this->preview = $preview;
        $this->status = self::READY;
    }

    public function stop(string $status): void
    {
        $this->status = $status;
    }
}
