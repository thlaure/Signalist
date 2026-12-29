<?php

declare(strict_types=1);

namespace App\Domain\Feed\DTO;

use DateTimeImmutable;

/** A page that a site lists, not read yet: it may not be an article. */
final readonly class WebsitePage
{
    public function __construct(public string $url, public ?DateTimeImmutable $changedAt = null)
    {
    }
}
