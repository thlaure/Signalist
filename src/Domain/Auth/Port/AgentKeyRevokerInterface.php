<?php

declare(strict_types=1);

namespace App\Domain\Auth\Port;

use App\Entity\User;

interface AgentKeyRevokerInterface
{
    public function revokeAll(User $user): void;
}
