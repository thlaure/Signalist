<?php

declare(strict_types=1);

namespace App\Infrastructure\RSS;

/**
 * Represents the result of fetching an RSS feed.
 */
final readonly class RssFetchResult
{
    /**
     * @param RssFetchedArticle[] $articles
     * @param string|null $discoveredUrl address of the feed when the requested address was a web page announcing it
     */
    public function __construct(
        public string $feedTitle,
        public array $articles,
        public ?string $discoveredUrl = null,
    ) {
    }
}
