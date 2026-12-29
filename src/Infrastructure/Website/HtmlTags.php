<?php

declare(strict_types=1);

namespace App\Infrastructure\Website;

use const ENT_HTML5;
use const ENT_QUOTES;
use const PREG_SET_ORDER;
use const PREG_UNMATCHED_AS_NULL;

use function strlen;

/**
 * Reads a few tags of a web page without building its tree.
 *
 * The page is hostile input. An HTML parser rebuilds a tree that a few kilobytes of badly nested tags can blow up
 * to hundreds of megabytes, so everything here is a scan in linear time.
 */
final readonly class HtmlTags
{
    private const int MAX_TAG_BYTES = 4096;

    private const string ATTRIBUTE = '~(?<![\w-])([\w-]++)\s*+=\s*+(?:"([^"]*+)"|\'([^\']*+)\'|([^\s"\']++))~';

    /**
     * @param non-empty-list<string> $names in lower case
     *
     * @return list<array{name: string, attributes: array<string, string>}> in the order of the page
     */
    public function find(string $html, array $names): array
    {
        preg_match_all('~<('.implode('|', $names).')\s([^<>]*+)>~i', $html, $tags, PREG_SET_ORDER);

        return array_map(fn (array $tag): array => ['name' => strtolower($tag[1]), 'attributes' => $this->attributes($tag[2])], $tags);
    }

    public function withoutComments(string $html): string
    {
        return $this->without($html, '<!--', '-->');
    }

    /** Also drops what follows a block that never ends. */
    public function withoutBlock(string $html, string $name): string
    {
        return $this->without($html, '<'.$name, '</'.$name.'>');
    }

    /** @return list<string> what each block contains, up to the first closing tag */
    public function blocks(string $html, string $name): array
    {
        $blocks = [];
        $position = 0;
        while (false !== ($start = stripos($html, '<'.$name, $position))) {
            $end = stripos($html, '</'.$name, $start);

            if (false === $end) {
                break;
            }
            $position = $end + 1;
            $open = strpos($html, '>', $start);

            if (false !== $open && $open < $end && 1 === preg_match('~\G[\s>/]~', $html, offset: $start + 1 + strlen($name))) {
                $blocks[] = substr($html, $open + 1, $end - $open - 1);
            }
        }

        return $blocks;
    }

    public function text(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private function without(string $html, string $open, string $close): string
    {
        $kept = '';
        $position = 0;
        $search = $position;
        while (false !== ($start = stripos($html, $open, $search))) {
            // <header> is not <head>.
            if (1 === preg_match('~\G[a-z0-9-]~i', $html, offset: $start + strlen($open)) && '<!--' !== $open) {
                $search = $start + 1;

                continue;
            }
            $kept .= substr($html, $position, $start - $position);
            $end = stripos($html, $close, $start);

            if (false === $end) {
                return $kept;
            }
            $position = $end + strlen($close);
            $search = $position;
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
}
