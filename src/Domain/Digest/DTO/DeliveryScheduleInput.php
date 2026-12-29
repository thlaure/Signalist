<?php

declare(strict_types=1);

namespace App\Domain\Digest\DTO;

use App\Entity\DeliverySchedule;
use DateTimeZone;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class DeliveryScheduleInput
{
    public function __construct(
        #[Assert\Range(min: 1, max: 7)] public int $day,
        #[Assert\Range(min: 0, max: 23)] public int $hour,
        /** Browsers still send old names such as Asia/Calcutta. */
        #[Assert\Timezone(zone: DateTimeZone::ALL_WITH_BC)] #[Assert\Length(max: 64)] public string $timezone,
    ) {
    }

    public function toSchedule(): DeliverySchedule
    {
        return new DeliverySchedule($this->day, $this->hour, $this->timezone);
    }
}
