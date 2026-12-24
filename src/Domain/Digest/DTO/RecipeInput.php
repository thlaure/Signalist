<?php

declare(strict_types=1);

namespace App\Domain\Digest\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RecipeInput
{
    public function __construct(#[Assert\NotBlank(normalizer: 'trim')] #[Assert\Length(max: 300)] public string $words)
    {
    }
}
