<?php

declare(strict_types=1);

namespace App\Domain\Digest\Handler;

use App\Domain\Digest\DTO\MailRatingInput;
use App\Domain\Digest\Exception\InvalidRatingLinkException;
use App\Domain\Digest\Port\RatingLinkInterface;
use App\Domain\Privacy\Service\AccountActivity;
use App\Entity\Organization;
use App\Entity\User;
use App\Entity\WeeklyDigest;

use function count;

use const DATE_ATOM;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

final readonly class DigestHandler
{
    public function __construct(private EntityManagerInterface $entityManager, private RatingLinkInterface $ratingLink, private AccountActivity $activity)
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
        $this->change($this->get($user, $id), static fn (WeeklyDigest $digest) => $digest->markRead($url, $isRead));
    }

    /** @param ?bool $isUseful null takes the opinion back */
    public function rate(User $user, string $id, string $url, ?bool $isUseful): void
    {
        $this->change($this->get($user, $id), static fn (WeeklyDigest $digest) => $digest->rate($url, $isUseful));
    }

    public function rateFromMail(MailRatingInput $input): void
    {
        $digest = $this->ratingLink->isValid($input->digest, $input->article, $input->signature) ? $this->entityManager->find(WeeklyDigest::class, Uuid::fromString($input->digest)) : null;
        $url = $digest?->getItems()[$input->article]['url'] ?? null;

        if (!$digest instanceof WeeklyDigest || null === $url) {
            throw new InvalidRatingLinkException();
        }
        $this->change($digest, static fn (WeeklyDigest $digest) => $digest->rate($url, $input->isUseful));
        // The only sign of life of somebody who reads the emails without opening the app.
        $this->activity->record($digest->getOwner());
    }

    /** @param callable(WeeklyDigest): void $change */
    private function change(WeeklyDigest $digest, callable $change): void
    {
        $this->entityManager->wrapInTransaction(function () use ($digest, $change): void {
            // Two quick clicks must not lose one of the marks.
            $this->entityManager->refresh($digest, LockMode::PESSIMISTIC_WRITE);
            $change($digest);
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
            'items' => array_map(static fn (array $item): array => [...$item, 'isRead' => $digest->isRead($item['url']), 'isUseful' => $digest->isUseful($item['url'])], $digest->getItems()),
            'discardedCount' => count($digest->getDiscarded()),
            'sentAt' => $digest->getSentAt()?->format(DATE_ATOM),
        ];
    }
}
