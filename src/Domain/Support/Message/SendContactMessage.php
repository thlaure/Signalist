<?php

declare(strict_types=1);

namespace App\Domain\Support\Message;

final readonly class SendContactMessage
{
    public function __construct(public string $userId, public string $text)
    {
    }
}
