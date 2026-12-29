<?php

declare(strict_types=1);

namespace App\Domain\Feed\DTO;

final readonly class Website
{
    /** @param list<WebsitePage> $pages newest first */
    public function __construct(public string $title, public array $pages)
    {
    }
}
