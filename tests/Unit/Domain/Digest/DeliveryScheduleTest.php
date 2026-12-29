<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Digest;

use App\Entity\DeliverySchedule;

use const DATE_ATOM;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeliveryScheduleTest extends TestCase
{
    #[DataProvider('runs')]
    public function testItKnowsTheMomentsAroundNow(DeliverySchedule $schedule, string $now, string $last, string $next): void
    {
        $now = new DateTimeImmutable($now);
        $this->assertSame([$last, $next], [$schedule->lastRun($now)->format(DATE_ATOM), $schedule->nextRun($now)->format(DATE_ATOM)]);
    }

    /** @return iterable<string, array{DeliverySchedule, string, string, string}> */
    public static function runs(): iterable
    {
        yield 'just before' => [new DeliverySchedule(), '2026-10-19T05:59:59Z', '2026-10-12T08:00:00+02:00', '2026-10-19T08:00:00+02:00'];

        yield 'exactly then' => [new DeliverySchedule(), '2026-10-19T06:00:00Z', '2026-10-19T08:00:00+02:00', '2026-10-26T08:00:00+01:00'];

        yield 'the clocks change' => [new DeliverySchedule(), '2026-10-25T23:30:00Z', '2026-10-19T08:00:00+02:00', '2026-10-26T08:00:00+01:00'];

        yield 'an hour skipped this week' => [new DeliverySchedule(7, 2), '2027-03-28T01:00:00Z', '2027-03-28T03:00:00+02:00', '2027-04-04T02:00:00+02:00'];

        yield 'an hour skipped next week' => [new DeliverySchedule(7, 2), '2027-03-27T12:00:00Z', '2027-03-21T02:00:00+01:00', '2027-03-28T03:00:00+02:00'];

        yield 'Sunday evening elsewhere' => [new DeliverySchedule(7, 20, 'America/New_York'), '2026-12-28T00:30:00Z', '2026-12-20T20:00:00-05:00', '2026-12-27T20:00:00-05:00'];

        yield 'midnight' => [new DeliverySchedule(3, 0, 'Asia/Tokyo'), '2026-12-29T15:00:00Z', '2026-12-30T00:00:00+09:00', '2027-01-06T00:00:00+09:00'];
    }
}
