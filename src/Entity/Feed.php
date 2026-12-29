<?php

declare(strict_types=1);

namespace App\Entity;

use function array_slice;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function in_array;

use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'feed')]
#[ORM\UniqueConstraint(name: 'uniq_feed_url_owner', columns: ['url', 'owner_id'], options: ['where' => 'organization_id IS NULL'])]
#[ORM\UniqueConstraint(name: 'uniq_feed_url_organization', columns: ['url', 'organization_id'], options: ['where' => 'organization_id IS NOT NULL'])]
class Feed
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAUSED = 'paused';

    public const STATUS_ERROR = 'error';

    /** The address answers, without giving a feed. */
    public const string ERROR_NO_FEED = 'no_feed';

    public const string ERROR_UNREACHABLE = 'unreachable';

    /** The site says that robots, or AI tools, may not read it. */
    public const string ERROR_REFUSED = 'refused';

    /** What {@see getReadingState()} answers. */
    public const string SEARCHING = 'searching';

    public const string READ = 'read';

    /** The owner already has this feed. */
    public const string ERROR_DUPLICATE = 'duplicate';

    private const int MAX_IGNORED_PAGES = 500;

    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(length: 255)]
    private string $title;

    #[ORM\Column(length: 2048)]
    private string $url;

    #[ORM\Column(length: 20, options: ['default' => 'active'])]
    private string $status = self::STATUS_ACTIVE;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $lastError = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $lastFetchedAt = null;

    /** One of the ERROR_* codes, for clients that translate the message. */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $errorCode = null;

    /** Lease written when a crawl is queued; the source is queued again only after it expires. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $crawlDispatchedAt = null;

    /** Last completed digest edition that quoted this source. The least recently quoted sources come first. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $lastDigestAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $updatedAt;

    #[ORM\ManyToOne(targetEntity: Category::class, inversedBy: 'feeds')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Category $category;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private User $owner;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Organization $organization = null;

    #[ORM\Column(length: 20, options: ['default' => 'rss'])]
    private string $source = 'rss';

    /** The site has no feed: the pages that it lists are read one by one. */
    #[ORM\Column(options: ['default' => false])]
    private bool $isReadFromPages = false;

    /** The pages come from the links of the address, compared with the last visit, and not from a sitemap. */
    #[ORM\Column(options: ['default' => false])]
    private bool $isReadFromLinks = false;

    /** @var list<string> hashes of the pages that must not be opened again, the last seen at the end */
    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    private array $ignoredPages = [];

    /** @var Collection<int, Article> */
    #[ORM\OneToMany(targetEntity: Article::class, mappedBy: 'feed', orphanRemoval: true)]
    private Collection $articles;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new DateTimeImmutable();
        $this->updatedAt = new DateTimeImmutable();
        $this->articles = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function setUrl(string $url): self
    {
        $this->url = $url;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function setLastError(?string $lastError): self
    {
        $this->lastError = $lastError;

        return $this;
    }

    /** Where the reading of this source is, for the person who follows it. */
    public function getReadingState(): string
    {
        return match (true) {
            self::ERROR_DUPLICATE === $this->errorCode => 'duplicate',
            self::STATUS_PAUSED === $this->status => 'paused',
            null !== $this->lastError || self::STATUS_ERROR === $this->status => 'error',
            default => $this->lastFetchedAt instanceof DateTimeImmutable ? self::READ : self::SEARCHING,
        };
    }

    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    public function setErrorCode(?string $errorCode): self
    {
        $this->errorCode = $errorCode;

        return $this;
    }

    public function crawlDispatched(): self
    {
        $this->crawlDispatchedAt = new DateTimeImmutable();

        return $this;
    }

    public function getCrawlDispatchedAt(): ?DateTimeImmutable
    {
        return $this->crawlDispatchedAt;
    }

    public function getLastFetchedAt(): ?DateTimeImmutable
    {
        return $this->lastFetchedAt;
    }

    public function setLastFetchedAt(?DateTimeImmutable $lastFetchedAt): self
    {
        $this->lastFetchedAt = $lastFetchedAt;

        return $this;
    }

    public function getLastDigestAt(): ?DateTimeImmutable
    {
        return $this->lastDigestAt;
    }

    public function setLastDigestAt(?DateTimeImmutable $lastDigestAt): self
    {
        $this->lastDigestAt = $lastDigestAt;

        return $this;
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

    public function getCategory(): Category
    {
        return $this->category;
    }

    public function setCategory(Category $category): self
    {
        $this->category = $category;
        $this->organization = $category->getOrganization();

        return $this;
    }

    /** @return Collection<int, Article> */
    public function getArticles(): Collection
    {
        return $this->articles;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getOrganization(): ?Organization
    {
        return $this->organization;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function setSource(string $source): self
    {
        $this->source = $source;

        return $this;
    }

    public function isReadFromPages(): bool
    {
        return $this->isReadFromPages;
    }

    public function isReadFromLinks(): bool
    {
        return $this->isReadFromLinks;
    }

    public function setReadFromPages(bool $isReadFromPages, bool $fromLinks = false): self
    {
        $this->isReadFromPages = $isReadFromPages;
        $this->isReadFromLinks = $isReadFromPages && $fromLinks;

        return $this;
    }

    public function ignoresPage(string $url): bool
    {
        return in_array(hash('xxh128', $url), $this->ignoredPages, true);
    }

    /** Those still listed go back to the end: only pages gone from the site are forgotten. */
    public function ignorePages(string ...$urls): self
    {
        $hashes = array_values(array_unique(array_map(static fn (string $url): string => hash('xxh128', $url), $urls)));
        $this->ignoredPages = array_slice([...array_values(array_diff($this->ignoredPages, $hashes)), ...$hashes], -self::MAX_IGNORED_PAGES);

        return $this;
    }

    public function setOwner(User $owner): self
    {
        $this->owner = $owner;

        return $this;
    }
}
