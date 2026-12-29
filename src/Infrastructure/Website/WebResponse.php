<?php

declare(strict_types=1);

namespace App\Infrastructure\Website;

final readonly class WebResponse
{
    /** @param array<string, list<string>> $headers names in lower case */
    public function __construct(public string $content, public string $url, public array $headers)
    {
    }

    public function header(string $name): string
    {
        return implode(', ', $this->headers[$name] ?? []);
    }
}
