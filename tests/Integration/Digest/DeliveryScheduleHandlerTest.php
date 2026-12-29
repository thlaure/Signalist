<?php

declare(strict_types=1);

namespace App\Tests\Integration\Digest;

use App\Domain\Digest\Handler\DeliveryScheduleHandler;
use App\Entity\DeliverySchedule;
use App\Entity\Organization;
use App\Entity\User;
use App\Entity\WeeklyDigest;
use App\Tests\Integration\DatabaseTestCase;
use DateTimeImmutable;

final class DeliveryScheduleHandlerTest extends DatabaseTestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = new User()->setEmail('reader@example.test')->setPassword('hash');
        $this->entityManager->persist($this->user);
        $this->entityManager->flush();
    }

    public function testANewMomentIsTheNextOneOfItsKind(): void
    {
        $schedule = $this->inDays(2);
        $this->save($this->user, $schedule);

        $this->assertSame($schedule->nextRun(new DateTimeImmutable())->getTimestamp(), $this->user->getNextDigestAt()->getTimestamp());
        $this->assertSame(new DateTimeImmutable('+2 days')->format('Y-m-d'), $this->user->getNextDigestAt()->format('Y-m-d'));
    }

    public function testChangingTheDayEveryDayDoesNotBringAnEmailEveryDay(): void
    {
        $last = new DateTimeImmutable('-1 day');
        $this->entityManager->persist(new WeeklyDigest($this->user, $last->format('Y-m-d'), cutoffAt: $last));
        $this->entityManager->flush();

        $this->save($this->user, $this->inDays(1));
        $this->assertGreaterThan(new DateTimeImmutable('+7 days'), $this->user->getNextDigestAt());

        $this->save($this->user, $this->inDays(4));
        $this->assertLessThan(new DateTimeImmutable('+5 days'), $this->user->getNextDigestAt());
    }

    public function testTheEmailOfATeamHasItsOwnMoment(): void
    {
        $team = new Organization('Les Devs');
        $last = new DateTimeImmutable('-1 day');
        $this->entityManager->persist($team);
        $this->entityManager->persist(new WeeklyDigest($this->user, $last->format('Y-m-d'), cutoffAt: $last));
        $this->entityManager->flush();
        $before = $this->user->getNextDigestAt();

        $this->save($team, $this->inDays(1));
        $this->assertLessThan(new DateTimeImmutable('+2 days'), $team->getNextDigestAt(), 'Personal emails do not delay those of the team.');
        $this->assertSame($before, $this->user->getNextDigestAt());
    }

    private function save(User|Organization $scope, DeliverySchedule $schedule): void
    {
        new DeliveryScheduleHandler($this->entityManager)->save($scope, $schedule);
        $this->entityManager->refresh($scope);
    }

    private function inDays(int $days): DeliverySchedule
    {
        return new DeliverySchedule((int) new DateTimeImmutable('+'.$days.' days')->format('N'), 12, 'UTC');
    }
}
