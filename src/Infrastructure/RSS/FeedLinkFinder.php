<?php

declare(strict_types=1);

namespace App\Infrastructure\RSS;

use App\Infrastructure\Website\HtmlTags;

use function in_array;
use function strlen;

use Uri\WhatWg\Url;

/** Finds the feed that a web page announces with <link rel="alternate">. */
final readonly class FeedLinkFinder
{
    private const array FEED_TYPES = ['application/rss+xml', 'application/atom+xml'];

    private const int MAX_SCANNED_BYTES = 256 * 1024;

    private const int MAX_URL_LENGTH = 2048;

    public function __construct(private HtmlTags $html = new HtmlTags())
    {
    }

    /** @return string|null absolute HTTP(S) URL of the first feed, usually the main one */
    public function find(string $html, string $pageUrl): ?string
    {
        $tags = $this->html->find($this->html->withoutComments(substr($html, 0, self::MAX_SCANNED_BYTES)), ['base', 'link']);
        $base = Url::parse($pageUrl);
        $hrefs = [];
        $hasBase = false;
        foreach ($tags as ['name' => $name, 'attributes' => $attributes]) {
            $href = trim($attributes['href'] ?? '');

            if ('link' === $name) {
                $hrefs[] = $this->isFeed($attributes) ? $href : '';
            } elseif (!$hasBase && '' !== $href) {
                $base = Url::parse($href, $base) ?? $base;
                $hasBase = true;
            }
        }
        foreach ($hrefs as $href) {
            $url = '' === $href ? null : $this->resolve($href, $base);

            if (null !== $url) {
                return $url;
            }
        }

        return null;
    }

    /** @param array<string, string> $attributes */
    private function isFeed(array $attributes): bool
    {
        $relations = preg_split('/\s+/', strtolower($attributes['rel'] ?? '')) ?: [];
        $type = strtolower(trim(explode(';', $attributes['type'] ?? '')[0]));

        return in_array('alternate', $relations, true) && in_array($type, self::FEED_TYPES, true);
    }

    private function resolve(string $href, ?Url $base): ?string
    {
        $url = Url::parse($href, $base);

        if (!$url instanceof Url || !in_array($url->getScheme(), ['http', 'https'], true) || null !== $url->getUsername()) {
            return null;
        }
        $address = $url->withFragment(null)->toAsciiString();

        return strlen($address) > self::MAX_URL_LENGTH ? null : $address;
    }
}
