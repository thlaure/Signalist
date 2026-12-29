<?php

declare(strict_types=1);

namespace App\Domain\Digest\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ReadingGoalInput
{
    public function __construct(
        /** Null or blank removes it. */
        #[Assert\Length(max: 300)] public ?string $goal = null,
    ) {
    }
}
