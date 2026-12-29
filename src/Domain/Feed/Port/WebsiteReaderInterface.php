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
     * The dated pages of its sitemap.
     *
     * @throws NoFeedFoundException When the site has no dated list of its pages
     * @throws WebsiteRefusesException
     * @throws RuntimeException When the site does not answer
     */
    public function open(string $url): Website;

    /**
     * The links of the page that may lead to articles, in its order and without a date.
     *
     * @throws NoFeedFoundException When the page has no such link
     * @throws WebsiteRefusesException
     * @throws RuntimeException When the site does not answer
     */
    public function links(string $url): Website;

    /**
     * @throws WebsiteRefusesException
     * @throws RuntimeException When the page does not answer
     *
     * @return RssFetchedArticle|null without a date when the page gives none, null when the page is not an article
     */
    public function article(string $url): ?RssFetchedArticle;
}
