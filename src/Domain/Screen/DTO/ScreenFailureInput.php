<?php

declare(strict_types=1);

namespace App\Domain\Screen\DTO;

use Symfony\Component\Validator\Constraints as Assert;

/** What the browser says when the code of a trial does not run. */
final readonly class ScreenFailureInput
{
    public function __construct(#[Assert\Uuid] public string $id, #[Assert\NotBlank(normalizer: 'trim')] #[Assert\Length(max: 300)] public string $error)
    {
    }
}
