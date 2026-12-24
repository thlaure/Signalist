<?php

declare(strict_types=1);

namespace App\Domain\Organization\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class OrganizationInput
{
    public function __construct(#[Assert\NotBlank(normalizer: 'trim')] #[Assert\Length(max: 60)] #[Assert\Regex('#^(?!.*(?:://|\.\p{L}{2}))[^\p{C}<>]+$#iu', message: 'Use a plain name, without a link.')] public string $name)
    {
    }
}
