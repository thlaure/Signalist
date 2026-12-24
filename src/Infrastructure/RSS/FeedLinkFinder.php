<?php

declare(strict_types=1);

namespace App\Infrastructure\RSS;

use const ENT_HTML5;
use const ENT_QUOTES;

use function in_array;

use const PREG_SET_ORDER;
use const PREG_UNMATCHED_AS_NULL;

use function strlen;

use Uri\WhatWg\Url;

/**
 * Finds the feed that a web page announces with <link rel="alternate">.
 *
 * The page is hostile input. An HTML parser rebuilds a tree that a few kilobytes of badly nested tags can blow up
 * to hundreds of megabytes, so this class only scans the start of the page for two tags, in linear time.
 */
final readonly class FeedLinkFinder
{
    private const array FEED_TYPES = ['application/rss+xml', 'application/atom+xml'];

    private const int MAX_SCANNED_BYTES = 256 * 1024;

    private const int MAX_TAG_BYTES = 4096;

    private const int MAX_URL_LENGTH = 2048;

    private const string TAG = '~<(base|link)\s([^<>]*+)>~i';

    private const string ATTRIBUTE = '~(?<![\w-])([\w-]++)\s*+=\s*+(?:"([^"]*+)"|\'([^\']*+)\'|([^\s"\']++))~';

    /** @return string|null absolute HTTP(S) URL of the first feed, usually the main one */
    public function find(string $html, string $pageUrl): ?string
    {
        preg_match_all(self::TAG, $this->withoutComments(substr($html, 0, self::MAX_SCANNED_BYTES)), $tags, PREG_SET_ORDER);
        $base = Url::parse($pageUrl);
        $hrefs = [];
        $hasBase = false;
        foreach ($tags as [, $name, $source]) {
            $attributes = $this->attributes($source);
            $href = trim($attributes['href'] ?? '');

            if ('link' === strtolower($name)) {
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

    private function withoutComments(string $html): string
    {
        $kept = '';
        $position = 0;
        while (false !== ($start = strpos($html, '<!--', $position))) {
            $kept .= substr($html, $position, $start - $position);
            $end = strpos($html, '-->', $start);

            if (false === $end) {
                return $kept;
            }
            $position = $end + 3;
        }

        return $kept.substr($html, $position);
    }

    /** @return array<string, string> */
    private function attributes(string $source): array
    {
        if (strlen($source) > self::MAX_TAG_BYTES) {
            return [];
        }
        preg_match_all(self::ATTRIBUTE, $source, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $attributes = [];
        foreach ($matches as $match) {
            $value = $match[2] ?? $match[3] ?? $match[4] ?? '';
            $attributes[strtolower($match[1])] ??= html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $attributes;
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
