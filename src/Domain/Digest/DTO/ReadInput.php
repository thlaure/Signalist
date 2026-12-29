<?php

declare(strict_types=1);

namespace App\Domain\Digest\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ReadInput
{
    /** @param ?string $url null for every article of the digest */
    public function __construct(public bool $isRead, #[Assert\Length(max: 2048)] public ?string $url = null)
    {
    }
}
