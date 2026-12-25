<?php

declare(strict_types=1);

namespace App\Domain\Auth\Command;

final readonly class RequestPasswordResetCommand
{
    public function __construct(
        public string $email,
    ) {
    }
}
