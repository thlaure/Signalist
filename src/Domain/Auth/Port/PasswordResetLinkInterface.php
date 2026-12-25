<?php

declare(strict_types=1);

namespace App\Domain\Auth\Port;

use App\Entity\User;

interface PasswordResetLinkInterface
{
    public function generate(User $user): string;

    public function isValid(User $user, int $expiresAt, string $signature): bool;
}
