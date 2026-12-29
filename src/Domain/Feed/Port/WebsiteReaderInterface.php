<?php

declare(strict_types=1);

namespace App\Domain\Feed\Port;

use App\Domain\Feed\DTO\Website;
use App\Domain\Feed\Exception\NoFeedFoundException;
use App\Domain\Feed\Exception\WebsiteRefusesException;
use App\Infrastructure\RSS\RssFetchedArticle;
use RuntimeException;

/** Reads a site that announces no feed. */
interface WebsiteReaderInterface
{
    /** @return list<string> where a feed often is, even when no page says so */
    public function likelyFeeds(string $url): array;

    /**
     * @throws NoFeedFoundException When the site has no dated list of its pages
     * @throws WebsiteRefusesException
     * @throws RuntimeException When the site does not answer
     */
    public function open(string $url): Website;

    /**
     * @throws WebsiteRefusesException
     * @throws RuntimeException When the page does not answer
     *
     * @return RssFetchedArticle|null null when the page is not an article
     */
    public function article(string $url): ?RssFetchedArticle;
}
