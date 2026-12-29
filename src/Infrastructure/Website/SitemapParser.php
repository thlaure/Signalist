<?php

declare(strict_types=1);

namespace App\Infrastructure\Website;

use App\Domain\Feed\DTO\WebsitePage;
use DateTimeImmutable;
use DateTimeZone;
use Exception;

use const LIBXML_NOERROR;
use const LIBXML_NONET;
use const LIBXML_NOWARNING;

use function strlen;

use XMLReader;

/** Reads the list of its pages that a site publishes, or the list of its lists. One pass, without a tree. */
final readonly class SitemapParser
{
    private const int MAX_ENTRIES = 50_000;

    private const int MAX_URL = 2048;

    /** @return array{pages: list<WebsitePage>, sitemaps: list<array{url: string, changedAt: ?DateTimeImmutable}>} */
    public function parse(string $xml): array
    {
        $pages = [];
        $sitemaps = [];
        $reader = XMLReader::XML(trim($xml), null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        if (!$reader instanceof XMLReader) {
            return ['pages' => [], 'sitemaps' => []];
        }
        $previous = libxml_use_internal_errors(true);

        try {
            $entry = [];
            $field = '';
            $count = 0;
            while ($reader->read() && $count < self::MAX_ENTRIES) {
                switch ($reader->nodeType) {
                    case XMLReader::DOC_TYPE:
                        return ['pages' => [], 'sitemaps' => []];
                    case XMLReader::ELEMENT:
                        // An image of the page has its own address, in <image:loc>.
                        $field = 'loc' === $reader->localName && '' !== $reader->prefix ? '' : $reader->localName;

                        if ('url' === $field || 'sitemap' === $field) {
                            $entry = [];
                        }

                        break;
                    case XMLReader::TEXT:
                    case XMLReader::CDATA:
                        $entry[$field] ??= trim($reader->value);

                        break;
                    case XMLReader::END_ELEMENT:
                        $url = $entry['loc'] ?? '';
                        $field = '';

                        if (('url' !== $reader->localName && 'sitemap' !== $reader->localName) || '' === $url || strlen($url) > self::MAX_URL) {
                            break;
                        }
                        ++$count;
                        $changedAt = $this->date($entry['publication_date'] ?? $entry['lastmod'] ?? '');

                        if ('sitemap' === $reader->localName) {
                            $sitemaps[] = ['url' => $url, 'changedAt' => $changedAt];
                        } elseif ($changedAt instanceof DateTimeImmutable) {
                            $pages[] = new WebsitePage($url, $changedAt);
                        }
                        $entry = [];

                        break;
                }
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return ['pages' => $pages, 'sitemaps' => $sitemaps];
    }

    private function date(string $date): ?DateTimeImmutable
    {
        try {
            return 1 === preg_match('/^\d{4}-\d{2}/', $date) ? new DateTimeImmutable($date, new DateTimeZone('UTC')) : null;
        } catch (Exception) {
            return null;
        }
    }
}
