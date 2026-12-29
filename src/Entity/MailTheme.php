<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/** How the weekly email looks, for one person or for one team. No row means the look of Signalist. */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_mail_theme_owner', columns: ['owner_id'])]
#[ORM\UniqueConstraint(name: 'uniq_mail_theme_organization', columns: ['organization_id'])]
final class MailTheme
{
    public const string DEFAULT_COLOR = '#4f46e5';

    public const array STYLES = ['simple', 'band', 'cards'];

    #[ORM\Id] #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(length: 7)]
    private string $color = self::DEFAULT_COLOR;

    #[ORM\Column(length: 10)]
    private string $style = 'simple';

    /** The name of the company, or whatever goes above the title. */
    #[ORM\Column(length: 60)]
    private string $name = '';

    /** A data URI: the logo travels inside the email, so opening it tells nobody. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $logo = null;

    /** Exactly one of the two is set once saved. */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: User::class)] #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')] private ?User $owner = null,
        #[ORM\ManyToOne(targetEntity: Organization::class)] #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')] private ?Organization $organization = null,
    ) {
        $this->id = Uuid::v7();
    }

    public function change(string $color, string $style, string $name, ?string $logo): self
    {
        $this->color = strtolower($color);
        $this->style = $style;
        $this->name = trim($name);
        $this->logo = $logo;

        return $this;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    public function getOrganization(): ?Organization
    {
        return $this->organization;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    public function getStyle(): string
    {
        return $this->style;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getLogo(): ?string
    {
        return $this->logo;
    }
}
