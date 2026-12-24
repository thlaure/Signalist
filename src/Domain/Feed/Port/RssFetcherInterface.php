<?php

declare(strict_types=1);

namespace App\Domain\Feed\Port;

use App\Domain\Feed\Exception\NoFeedFoundException;
use App\Infrastructure\RSS\RssFetchResult;
use RuntimeException;

interface RssFetcherInterface
{
    /**
     * Fetches and parses an RSS feed from the given URL, or from the feed that this web page announces.
     *
     * @throws NoFeedFoundException When the address answers without giving a feed
     * @throws RuntimeException When the feed cannot be fetched or parsed
     */
    public function fetch(string $url): RssFetchResult;
}
