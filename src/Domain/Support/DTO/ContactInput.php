<?php

declare(strict_types=1);

namespace App\Domain\Support\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ContactInput
{
    public function __construct(#[Assert\NotBlank(normalizer: 'trim')] #[Assert\Length(max: 3000)] public string $message)
    {
    }
}
