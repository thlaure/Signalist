<?php

declare(strict_types=1);

namespace App\Domain\Digest\Handler;

use App\Entity\Organization;
use App\Entity\User;
use App\Entity\WeeklyDigest;

use const DATE_ATOM;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

final readonly class DigestHandler
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /** @return list<WeeklyDigest> */
    public function list(User $user): array
    {
        return $this->entityManager->getRepository(WeeklyDigest::class)->findBy(['owner' => $user], ['period' => 'DESC', 'id' => 'DESC'], 100);
    }

    public function get(User $user, string $id): WeeklyDigest
    {
        $digest = Uuid::isValid($id) ? $this->entityManager->find(WeeklyDigest::class, Uuid::fromString($id)) : null;

        if (!$digest instanceof WeeklyDigest || !$digest->getOwner()->getId()->equals($user->getId())) {
            throw new NotFoundHttpException();
        }

        return $digest;
    }

    /** @param ?string $url null for every article of the digest */
    public function markRead(User $user, string $id, ?string $url, bool $isRead): void
    {
        $digest = $this->get($user, $id);
        $this->entityManager->wrapInTransaction(function () use ($digest, $url, $isRead): void {
            // Two quick clicks must not lose one of the marks.
            $this->entityManager->refresh($digest, LockMode::PESSIMISTIC_WRITE);
            $digest->markRead($url, $isRead);
        });
    }

    /** @return array<string, mixed> */
    public static function output(WeeklyDigest $digest): array
    {
        return [
            'id' => $digest->getId()->toRfc4122(),
            'team' => $digest->getOrganization() instanceof Organization ? ['id' => $digest->getOrganization()->getId()->toRfc4122(), 'name' => $digest->getOrganization()->getName()] : null,
            'kind' => $digest->getKind(),
            'period' => $digest->getPeriod(),
            'status' => $digest->getStatus(),
            'isInProgress' => $digest->isInProgress(),
            'isReadable' => $digest->isReadable(),
            'items' => array_map(static fn (array $item): array => [...$item, 'isRead' => $digest->isRead($item['url'])], $digest->getItems()),
            'sentAt' => $digest->getSentAt()?->format(DATE_ATOM),
        ];
    }
}
