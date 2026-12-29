<?php

declare(strict_types=1);

namespace App\Domain\Organization\DTO;

use App\Entity\Organization;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class OrganizationInput
{
    public function __construct(#[Assert\NotBlank(normalizer: 'trim')] #[Assert\Length(max: 60)] #[Assert\Regex(Organization::PLAIN_NAME, message: 'Use a plain name, without a link.')] public string $name)
    {
    }
}
