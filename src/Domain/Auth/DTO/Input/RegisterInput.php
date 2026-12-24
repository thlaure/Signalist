<?php

declare(strict_types=1);

namespace App\Domain\Auth\DTO\Input;

use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RegisterInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Email]
        public string $email,

        #[Assert\NotBlank]
        #[Assert\Length(min: 8, max: PasswordHasherInterface::MAX_PASSWORD_LENGTH)]
        public string $password,

        #[Assert\Choice(choices: ['en', 'fr'])]
        public ?string $locale = null,
    ) {
    }
}
