<?php

declare(strict_types=1);

namespace App\Infrastructure\RSS;

use function array_slice;

use DOMDocument;
use DOMDocumentType;
use DOMElement;
use DOMXPath;

use function iterator_to_array;

use const LIBXML_NONET;

/**
 * Bounds the work a feed can cause. Laminas searches the whole document several times for each entry,
 * so 5,000 tiny entries already take minutes.
 */
final readonly class FeedXmlGuard
{
    /** Kept at each end of the document: most feeds list the newest entries first, a few list them last. */
    private const int ENTRIES_PER_END = 100;

    private const int MAX_ELEMENTS = 20_000;

    private const string ENTRIES = '//*[local-name()="item" or local-name()="entry"]';

    /** @return string|null the XML, without its middle entries when there are many; null when it is not safe to read */
    public function limit(string $xml): ?string
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);

        try {
            if ('' === trim($xml) || !$document->loadXML(trim($xml), LIBXML_NONET) || $document->doctype instanceof DOMDocumentType) {
                return null;
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new DOMXPath($document);

        if ($this->count($xpath, self::ENTRIES) <= 2 * self::ENTRIES_PER_END) {
            return $this->count($xpath, '//*') > self::MAX_ELEMENTS ? null : $xml;
        }
        $entries = $xpath->query(self::ENTRIES);

        foreach (false === $entries ? [] : array_slice(iterator_to_array($entries, false), self::ENTRIES_PER_END, -self::ENTRIES_PER_END) as $entry) {
            if ($entry instanceof DOMElement) {
                $entry->remove();
            }
        }

        if ($this->count($xpath, '//*') > self::MAX_ELEMENTS) {
            return null;
        }

        return $document->saveXML() ?: null;
    }

    private function count(DOMXPath $xpath, string $expression): int
    {
        $count = $xpath->evaluate('count('.$expression.')');

        return is_numeric($count) ? (int) $count : 0;
    }
}
