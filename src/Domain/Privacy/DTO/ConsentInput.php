<?php

declare(strict_types=1);

namespace App\Domain\Privacy\DTO;

use App\Entity\UserConsent;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ConsentInput
{
    public function __construct(
        #[Assert\Choice(choices: UserConsent::PURPOSES)]
        public string $purpose,
        public bool $granted,
    ) {
    }
}
