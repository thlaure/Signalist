<?php

declare(strict_types=1);

namespace App\Domain\Support\Port;

use App\Domain\Support\DTO\OpenIssue;

interface IssueTrackerInterface
{
    public function configured(): bool;

    /** @return array{issues: list<OpenIssue>, isComplete: bool} newest first; not complete when there are too many to list */
    public function open(): array;

    /** @return array{int, string} number and address of the new issue */
    public function create(string $kind, string $title, string $body): array;
}
