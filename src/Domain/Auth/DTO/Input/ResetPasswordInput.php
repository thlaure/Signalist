<?php

declare(strict_types=1);

namespace App\Domain\Auth\DTO\Input;

use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Validator\Constraints as Assert;

/** Link fields are only checked by the signature: a damaged link is an invalid link, not a form error. */
final readonly class ResetPasswordInput
{
    public function __construct(
        public string $userId,
        public int $expiresAt,
        public string $signature,

        #[Assert\NotBlank]
        #[Assert\Length(min: 8, max: PasswordHasherInterface::MAX_PASSWORD_LENGTH)]
        public string $password,
    ) {
    }
}
