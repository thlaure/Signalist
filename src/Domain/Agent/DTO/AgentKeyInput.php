<?php

declare(strict_types=1);

namespace App\Domain\Agent\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class AgentKeyInput
{
    public function __construct(#[Assert\NotBlank(normalizer: 'trim')] #[Assert\Length(max: 60)] public string $name)
    {
    }
}
