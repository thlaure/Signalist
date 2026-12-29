<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function sprintf;

/** The day and hour of a weekly email, where its readers live: 8:00 stays 8:00 when the clocks change. */
#[ORM\Embeddable]
final class DeliverySchedule
{
    public function __construct(
        /** 1 is Monday, 7 is Sunday. */
        #[ORM\Column(type: Types::SMALLINT, options: ['default' => 1])] private int $day = 1,
        #[ORM\Column(type: Types::SMALLINT, options: ['default' => 8])] private int $hour = 8,
        #[ORM\Column(length: 64, options: ['default' => 'Europe/Paris'])] private string $timezone = 'Europe/Paris',
    ) {
    }

    public function getDay(): int
    {
        return $this->day;
    }

    public function getHour(): int
    {
        return $this->hour;
    }

    public function getTimezone(): string
    {
        return $this->timezone;
    }

    public function equals(self $other): bool
    {
        return [$this->day, $this->hour, $this->timezone] === [$other->day, $other->hour, $other->timezone];
    }

    /** The latest planned moment, this one included. */
    public function lastRun(DateTimeImmutable $now): DateTimeImmutable
    {
        $run = $now->setTimezone(new DateTimeZone($this->timezone))
            ->modify('monday this week')->modify(sprintf('+%d days', $this->day - 1))->setTime($this->hour, 0);

        return $run > $now ? $this->weekFrom($run, '-1 week') : $run;
    }

    /** The first planned moment after this one. */
    public function nextRun(DateTimeImmutable $now): DateTimeImmutable
    {
        return $this->weekFrom($this->lastRun($now), '+1 week');
    }

    /** The hour is set again: a run moved to 3:00, the night 2:00 does not exist, must not move the others. */
    private function weekFrom(DateTimeImmutable $run, string $step): DateTimeImmutable
    {
        return $run->modify($step)->setTime($this->hour, 0);
    }
}
