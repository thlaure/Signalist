<?php

declare(strict_types=1);

namespace App\Domain\Digest\Handler;

use App\Entity\DeliverySchedule;
use App\Entity\Organization;
use App\Entity\User;
use App\Entity\WeeklyDigest;

use const DATE_ATOM;

use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

use function is_string;

/** When the weekly email leaves: each person chooses for theirs, and the administrators of a team for the one of the team. */
final readonly class DeliveryScheduleHandler
{
    /** Changing the day every day must not bring an email every day. */
    private const string SHORTEST_WAIT = '+3 days -1 second';

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function save(User|Organization $scope, DeliverySchedule $schedule): void
    {
        $this->entityManager->wrapInTransaction(function () use ($scope, $schedule): void {
            $this->entityManager->refresh($scope, LockMode::PESSIMISTIC_WRITE);

            if ($scope->getSchedule()->equals($schedule)) {
                return;
            }
            $scope->reschedule($schedule, max([new DateTimeImmutable(), ...$this->earliest($scope)]));
        });
    }

    /** @return list<DateTimeImmutable> empty before the first weekly email */
    private function earliest(User|Organization $scope): array
    {
        $condition = $scope instanceof Organization ? 'd.organization = :scope' : 'd.owner = :scope AND d.organization IS NULL';
        $last = $this->entityManager->createQuery('SELECT MAX(d.cutoffAt) FROM '.WeeklyDigest::class.' d WHERE '.$condition)->setParameter('scope', $scope)->getSingleScalarResult();

        return is_string($last) ? [new DateTimeImmutable($last)->modify(self::SHORTEST_WAIT)] : [];
    }

    /** @return array{day: int, hour: int, timezone: string, nextRunAt: string} */
    public static function output(User|Organization $scope): array
    {
        $schedule = $scope->getSchedule();

        return ['day' => $schedule->getDay(), 'hour' => $schedule->getHour(), 'timezone' => $schedule->getTimezone(), 'nextRunAt' => self::nextRunAt($scope)];
    }

    /** The dispatcher runs every minute: a moment that has just passed is the one of the current email. */
    public static function nextRunAt(User|Organization $scope): string
    {
        $now = new DateTimeImmutable();

        return ($scope->getNextDigestAt() > $now ? $scope->getNextDigestAt() : $scope->getSchedule()->nextRun($now))->format(DATE_ATOM);
    }
}
