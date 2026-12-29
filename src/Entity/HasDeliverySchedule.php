<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;

/** For whoever gets a weekly email: a person or a team. Call reschedule() in the constructor. */
trait HasDeliverySchedule
{
    #[ORM\Embedded(class: DeliverySchedule::class, columnPrefix: 'delivery_')]
    private DeliverySchedule $schedule;

    /** The dispatcher prepares the email at this moment, then moves it to the next one. */
    #[ORM\Column]
    private DateTimeImmutable $nextDigestAt;

    public function getSchedule(): DeliverySchedule
    {
        return $this->schedule;
    }

    public function getNextDigestAt(): DateTimeImmutable
    {
        return $this->nextDigestAt;
    }

    public function reschedule(DeliverySchedule $schedule, DateTimeImmutable $after): void
    {
        $this->schedule = $schedule;
        // The database keeps no timezone.
        $this->nextDigestAt = $schedule->nextRun($after)->setTimezone(new DateTimeZone(date_default_timezone_get()));
    }
}
