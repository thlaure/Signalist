<?php

declare(strict_types=1);

namespace App\Domain\Digest\Service;

use App\Domain\Billing\Service\PlanCatalog;
use App\Entity\Feed;
use App\Entity\Organization;
use App\Entity\User;

use function count;

use Doctrine\ORM\EntityManagerInterface;

/** The sources of a person, or those a team shares. */
final readonly class SourcePolicy
{
    public function __construct(private EntityManagerInterface $em, private PlanCatalog $plans)
    {
    }

    /** @return list<Feed> */
    public function all(User|Organization $owner): array
    {
        $criteria = $owner instanceof Organization ? ['organization' => $owner] : ['owner' => $owner, 'organization' => null];

        return $this->em->getRepository(Feed::class)->findBy([...$criteria, 'source' => 'rss'], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    public function limit(User|Organization $owner): int
    {
        return $this->plans->limits($owner->getPlan())['feeds'];
    }

    /** Paused sources included. Premium quota for everyone: after a downgrade, users keep their sources and choose among them. */
    public function storageLimit(User|Organization $owner): int
    {
        return max($this->limit($owner), $this->plans->limits('team')['feeds']);
    }

    /** For a new source, which is active and stored. */
    public function hasRoom(User|Organization $owner): bool
    {
        return $this->canActivate($owner) && count($this->all($owner)) < $this->storageLimit($owner);
    }

    /** For a source already stored. */
    public function canActivate(User|Organization $owner): bool
    {
        return count($this->selected($owner)) < $this->limit($owner);
    }

    /** @return list<Feed> */
    public function selected(User|Organization $owner): array
    {
        return array_values(array_filter($this->all($owner), static fn (Feed $feed): bool => Feed::STATUS_PAUSED !== $feed->getStatus()));
    }

    public function needsSelection(User|Organization $owner): bool
    {
        return count($this->selected($owner)) > $this->limit($owner);
    }

    /** @return list<Feed> */
    public function active(User|Organization $owner): array
    {
        return $this->needsSelection($owner) ? [] : $this->selected($owner);
    }
}
