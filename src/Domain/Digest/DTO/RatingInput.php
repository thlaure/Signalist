<?php

declare(strict_types=1);

namespace App\Domain\Digest\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RatingInput
{
    /** @param ?bool $isUseful null takes the opinion back */
    public function __construct(#[Assert\NotBlank] #[Assert\Length(max: 2048)] public string $url, public ?bool $isUseful)
    {
    }
}
