<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** What a person or a team hopes to find in their articles, in their own words. The AI sorts with it. */
trait HasReadingGoal
{
    #[ORM\Column(length: 300, nullable: true)]
    private ?string $readingGoal = null;

    public function getReadingGoal(): ?string
    {
        return $this->readingGoal;
    }

    public function setReadingGoal(?string $goal): void
    {
        $goal = trim(preg_replace('/\s+/u', ' ', $goal ?? '') ?? '');
        $this->readingGoal = '' === $goal ? null : $goal;
    }
}
