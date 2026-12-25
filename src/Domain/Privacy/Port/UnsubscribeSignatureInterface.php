<?php

declare(strict_types=1);

namespace App\Domain\Privacy\Port;

use App\Entity\User;

interface UnsubscribeSignatureInterface
{
    public function isValid(User $user, string $signature): bool;
}
