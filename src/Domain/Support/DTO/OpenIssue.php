<?php

declare(strict_types=1);

namespace App\Domain\Support\DTO;

use DateTimeImmutable;

final readonly class OpenIssue
{
    public function __construct(public int $number, public string $title, public string $url, public string $kind, public DateTimeImmutable $createdAt, public bool $isOurs = false)
    {
    }
}
