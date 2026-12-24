<?php

declare(strict_types=1);

namespace App\Domain\Auth\Command;

use SensitiveParameter;

final readonly class ResetPasswordCommand
{
    public function __construct(
        public string $userId,
        public int $expiresAt,
        public string $signature,
        #[SensitiveParameter]
        public string $password,
    ) {
    }
}
