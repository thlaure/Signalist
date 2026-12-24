<?php

declare(strict_types=1);

namespace App\Infrastructure\RSS;

use App\Domain\Feed\Exception\NoFeedFoundException;
use App\Domain\Feed\Port\RssFetcherInterface;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

use const ENT_HTML5;
use const ENT_QUOTES;

use Exception;

use function is_array;
use function is_string;
use function iterator_to_array;

use Laminas\Feed\Reader\Entry\Atom;
use Laminas\Feed\Reader\Entry\EntryInterface;
use Laminas\Feed\Reader\Entry\Rss;
use Laminas\Feed\Reader\Feed\AbstractFeed;
use Laminas\Feed\Reader\Reader;

use function reset;

use RuntimeException;

use function strlen;

use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * RSS fetcher implementation using Laminas Feed.
 */
final readonly class LaminasFeedRssFetcher implements RssFetcherInterface
{
    private const int MAX_FEED_BYTES = 4 * 1024 * 1024;

    public function __construct(private HttpClientInterface $httpClient, private FeedLinkFinder $links = new FeedLinkFinder(), private FeedXmlGuard $guard = new FeedXmlGuard())
    {
    }

    public function fetch(string $url): RssFetchResult
    {
        try {
            ['content' => $content, 'url' => $finalUrl] = $this->download($url);
            $feed = $this->parse($content, $url);

            if ($feed instanceof AbstractFeed) {
                return $this->result($feed, $url);
            }
            // Not a feed: follow the one this page announces, once. That address must be a feed itself.
            $feedUrl = $this->links->find($content, $finalUrl) ?? throw new NoFeedFoundException('No feed at this address.');
            $feed = $this->parse($this->download($feedUrl)['content'], $feedUrl) ?? throw new NoFeedFoundException('The announced feed is not readable.');

            return $this->result($feed, $feedUrl, $feedUrl);
        } catch (NoFeedFoundException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new RuntimeException('Failed to fetch RSS feed.', $e->getCode(), previous: $e);
        }
    }

    /**
     * Every address goes through the same guards, a discovered one included: it is chosen by the page, not by the user.
     *
     * @return array{content: string, url: string} the body, and the address after redirects
     */
    private function download(string $url): array
    {
        $client = new NoPrivateNetworkHttpClient($this->httpClient);
        $response = $client->request('GET', $url, [
            'timeout' => 10,
            'max_duration' => 20,
            'max_redirects' => 3,
            'buffer' => false,
            'extra' => ['trace_content' => false],
        ]);

        if (200 !== $response->getStatusCode()) {
            $response->cancel();

            throw new RuntimeException('RSS source returned an unsuccessful response.');
        }

        $content = '';
        foreach ($client->stream($response) as $chunk) {
            $content .= $chunk->getContent();

            if (strlen($content) > self::MAX_FEED_BYTES) {
                $response->cancel();

                throw new RuntimeException('RSS source exceeded the response size limit.');
            }
        }
        $finalUrl = $response->getInfo('url');

        return ['content' => $content, 'url' => is_string($finalUrl) ? $finalUrl : $url];
    }

    /** @return AbstractFeed<Atom|Rss>|null null when the content is not a feed */
    private function parse(string $content, string $url): ?AbstractFeed
    {
        $xml = $this->guard->limit($content);

        if (null === $xml) {
            return null;
        }

        try {
            $feed = Reader::importString($xml);
        } catch (Exception) {
            return null;
        }

        if (!$feed instanceof AbstractFeed) {
            return null;
        }
        $feed->setOriginalSourceUri($url);

        return $feed;
    }

    /** @param AbstractFeed<Atom|Rss> $feed */
    private function result(AbstractFeed $feed, string $url, ?string $discoveredUrl = null): RssFetchResult
    {
        $feedTitle = trim($feed->getTitle() ?? '');
        $articles = [];

        foreach ($feed as $entry) {
            $guid = $entry->getId() ?? $entry->getLink() ?? '';

            if ('' === $guid) {
                continue;
            }

            $link = $entry->getLink();

            if (null === $link) {
                continue;
            }

            if ('' === $link) {
                continue;
            }

            $publishedAt = null;
            $dateModified = $entry->getDateModified();

            if ($dateModified instanceof DateTimeInterface) {
                $publishedAt = DateTimeImmutable::createFromInterface($dateModified)->setTimezone(new DateTimeZone('UTC'));
            }

            $articles[] = new RssFetchedArticle(
                guid: $guid,
                title: $entry->getTitle() ?? 'Untitled',
                url: $link,
                summary: $this->cleanText($entry->getDescription()),
                content: $entry->getContent(),
                author: $this->extractAuthor($entry),
                imageUrl: null,
                publishedAt: $publishedAt,
            );
        }

        return new RssFetchResult(
            feedTitle: '' === $feedTitle ? $url : $feedTitle,
            articles: $articles,
            discoveredUrl: $discoveredUrl,
        );
    }

    private function cleanText(?string $text): ?string
    {
        if (null === $text) {
            return null;
        }

        $stripped = strip_tags($text);
        $decoded = html_entity_decode($stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = trim((string) preg_replace('/\s+/u', ' ', $decoded));

        if ('' === $normalized || mb_strlen($normalized) < 30) {
            return null;
        }

        return $normalized;
    }

    private function extractAuthor(EntryInterface $entry): ?string
    {
        $authors = $entry->getAuthors();

        if (null === $authors) {
            return null;
        }

        // Convert iterable to array to safely access first element
        $authorsArray = iterator_to_array($authors);

        if ([] === $authorsArray) {
            return null;
        }

        $firstAuthor = reset($authorsArray);

        if (!is_array($firstAuthor)) {
            return null;
        }

        $name = $firstAuthor['name'] ?? null;

        return is_string($name) ? $name : null;
    }
}
