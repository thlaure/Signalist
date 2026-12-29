<?php

declare(strict_types=1);

namespace App\Domain\Digest\Handler;

use App\Domain\Billing\Exception\PlanLimitReachedException;
use App\Domain\Billing\Port\BillingGatewayInterface;
use App\Domain\Digest\Service\SourcePolicy;
use App\Domain\Feed\Exception\FeedUrlAlreadyExistsException;
use App\Domain\Feed\Message\CrawlFeedMessage;
use App\Domain\Privacy\Exception\ProcessingRestrictedException;
use App\Entity\Category;
use App\Entity\Feed;
use App\Entity\Organization;
use App\Entity\User;
use App\Entity\WeeklyDigest;

use function count;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

use function in_array;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

final readonly class SourceHandler
{
    public function __construct(private EntityManagerInterface $em, private SourcePolicy $policy, private MessageBusInterface $bus, private BillingGatewayInterface $billing)
    {
    }

    /** @return array<string, mixed> */
    public function list(User|Organization $scope): array
    {
        $sources = $this->policy->all($scope);
        $latest = $this->latestArticles($sources);

        return [
            'items' => array_map(static fn (Feed $feed): array => [...self::output($feed), 'latest' => $latest[$feed->getId()->toRfc4122()] ?? []], $sources),
            'limit' => $this->policy->limit($scope),
            'canAdd' => $this->policy->hasRoom($scope),
            'canActivate' => $this->policy->canActivate($scope),
            'canUpgrade' => $scope instanceof User && 'free' === $scope->getPlan() && $this->billing->configured(),
            'selectionRequired' => $this->policy->needsSelection($scope),
        ];
    }

    /** Callers check that the user may write in the team. */
    public function create(User $user, string $url, ?Organization $team = null): Feed
    {
        $scope = $team ?? $user;
        $feed = $this->em->wrapInTransaction(function () use ($user, $url, $team, $scope): Feed {
            $this->em->refresh($scope, LockMode::PESSIMISTIC_WRITE);

            if ($user->isProcessingRestricted()) {
                throw new ProcessingRestrictedException();
            }
            $stored = $this->policy->all($scope);
            foreach ($stored as $existing) {
                if ($existing->getUrl() === $url) {
                    throw new FeedUrlAlreadyExistsException($url);
                }
            }

            if (!$this->policy->hasRoom($scope)) {
                throw new PlanLimitReachedException('feeds');
            }
            $category = $this->em->getRepository(Category::class)->findOneBy([...$this->criteria($scope), 'slug' => 'digest-sources']);

            if (!$category instanceof Category) {
                $category = new Category()->setOwner($user)->setName('Sources')->setSlug('digest-sources');

                if ($team instanceof Organization) {
                    $category->setOrganization($team);
                }
                $this->em->persist($category);
            }
            $feed = new Feed()->setOwner($user)->setCategory($category)->setUrl($url)->setTitle($url)->crawlDispatched();
            $this->em->persist($feed);

            return $feed;
        });
        $this->bus->dispatch(new CrawlFeedMessage($feed->getId()->toRfc4122()));

        return $feed;
    }

    public function remove(User|Organization $scope, string $id): void
    {
        $this->em->remove($this->get($scope, $id));
        $this->em->flush();
        $this->resumeBlocked($scope);
    }

    /** @param list<string> $ids */
    public function select(User|Organization $scope, array $ids): void
    {
        $this->em->wrapInTransaction(function () use ($scope, $ids): void {
            $this->em->refresh($scope, LockMode::PESSIMISTIC_WRITE);

            if ($scope instanceof User && $scope->isProcessingRestricted()) {
                throw new ProcessingRestrictedException();
            }

            if (count($ids) > $this->policy->limit($scope)) {
                throw new PlanLimitReachedException('feeds');
            }
            foreach ($ids as $id) {
                $this->get($scope, $id);
            }
            foreach ($this->policy->all($scope) as $feed) {
                $feed->setStatus(in_array($feed->getId()->toRfc4122(), $ids, true) ? Feed::STATUS_ACTIVE : Feed::STATUS_PAUSED);
            }
            $this->resumeBlocked($scope);
        });
    }

    private function resumeBlocked(User|Organization $scope): void
    {
        if ($this->policy->needsSelection($scope)) {
            return;
        }
        // The dispatcher skips outdated editions before it queues anything, so none of them is sent late.
        foreach ($this->em->getRepository(WeeklyDigest::class)->findBy([...$this->criteria($scope), 'status' => 'selection_required']) as $digest) {
            $digest->setStatus('queued');
        }
        $this->em->flush();
    }

    /**
     * Shows at a glance whether the right part of a site is followed.
     *
     * @param list<Feed> $sources
     *
     * @return array<string, list<array{title: string, url: string}>> newest first, by source
     */
    private function latestArticles(array $sources): array
    {
        $latest = [];
        $rows = $this->em->getConnection()->executeQuery(<<<'SQL'
            SELECT source.id, article.title, article.url FROM feed source CROSS JOIN LATERAL (
                SELECT title, url, COALESCE(published_at, created_at) AS newest FROM article
                WHERE feed_id = source.id AND url ~* '^https?://' ORDER BY newest DESC, id DESC LIMIT 3
            ) article WHERE source.id IN (:ids) ORDER BY article.newest DESC
            SQL, ['ids' => array_map(static fn (Feed $feed): string => $feed->getId()->toRfc4122(), $sources)], ['ids' => ArrayParameterType::STRING]);
        /** @var array{id: string, title: string, url: string} $row */
        foreach ($rows->iterateAssociative() as $row) {
            $latest[$row['id']][] = ['title' => $row['title'], 'url' => $row['url']];
        }

        return $latest;
    }

    /** @return array<string, User|Organization|null> */
    private function criteria(User|Organization $scope): array
    {
        return $scope instanceof Organization ? ['organization' => $scope] : ['owner' => $scope, 'organization' => null];
    }

    private function get(User|Organization $scope, string $id): Feed
    {
        $feed = Uuid::isValid($id) ? $this->em->getRepository(Feed::class)->findOneBy([...$this->criteria($scope), 'id' => Uuid::fromString($id), 'source' => 'rss']) : null;

        return $feed ?? throw new NotFoundHttpException();
    }

    /** @return array{id: string, title: string, url: string, isActive: bool, state: string, errorCode: ?string} */
    public static function output(Feed $feed): array
    {
        return [
            'id' => $feed->getId()->toRfc4122(),
            'title' => $feed->getTitle(),
            'url' => $feed->getUrl(),
            'isActive' => Feed::STATUS_PAUSED !== $feed->getStatus(),
            'state' => $feed->getReadingState(),
            'errorCode' => $feed->getErrorCode(),
        ];
    }
}
