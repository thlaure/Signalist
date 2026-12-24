<?php

declare(strict_types=1);

namespace App\Domain\Auth\Message;

/** Carries no link and no secret: the worker looks the account up and signs the link itself. */
final readonly class SendPasswordResetEmailMessage
{
    public function __construct(
        public string $email,
    ) {
    }
}
