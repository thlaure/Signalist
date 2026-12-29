<?php

declare(strict_types=1);

namespace App\Infrastructure\Website;

use App\Infrastructure\RSS\RssFetchedArticle;

use function array_slice;
use function count;

use DateTimeImmutable;
use DateTimeZone;

use const ENT_QUOTES;

use Exception;

use function in_array;
use function is_array;
use function is_string;

use const PREG_OFFSET_CAPTURE;
use const PREG_SPLIT_DELIM_CAPTURE;

use function strlen;

/** Finds the title, the date and the text of an article in its page. A page that does not say when it was published is not an article. */
final readonly class ArticlePageParser
{
    private const array ARTICLE_TYPES = ['Article', 'NewsArticle', 'BlogPosting', 'TechArticle', 'ReportageNewsArticle', 'AnalysisNewsArticle', 'OpinionNewsArticle', 'ReviewNewsArticle', 'ScholarlyArticle', 'Report', 'LiveBlogPosting'];

    private const array NOT_TEXT = ['script', 'style', 'noscript', 'svg', 'nav', 'header', 'footer', 'aside', 'figure', 'template', 'button'];

    private const int MAX_JSON_BLOCKS = 10;

    private const int MAX_JSON_BYTES = 500_000;

    /** Below that, a block is an extract or a menu. */
    private const int ENOUGH_TEXT = 300;

    private const int SHORTEST_PARAGRAPH = 25;

    private const int MAX_TEXT = 20_000;

    public function __construct(private HtmlTags $html = new HtmlTags())
    {
    }

    public function article(string $page, string $url): ?RssFetchedArticle
    {
        $page = $this->html->withoutComments($page);
        $meta = $this->meta($page);
        $data = $this->structuredArticle($page);
        $type = strtolower($meta['og:type'] ?? '');
        // A plain date is only trusted on a page that does not say it is something else.
        $date = $this->date($data['datePublished'] ?? $meta['article:published_time'] ?? $meta['datepublished'] ?? $meta['date'] ?? null)
            ?? ('' === $type || 'article' === $type ? $this->visibleDate($page) : null);
        $title = $this->html->text($meta['og:title'] ?? $data['headline'] ?? $this->pageTitle($page));

        if (!$date instanceof DateTimeImmutable || '' === $title) {
            return null;
        }
        $text = $this->paragraphs($page, $data['articleBody'] ?? '');
        $summary = $this->html->text($meta['og:description'] ?? $meta['description'] ?? '');

        if ('' === $text && '' === $summary) {
            return null;
        }

        return new RssFetchedArticle(guid: $url, title: $title, url: $url, summary: '' === $summary ? null : $summary, content: '' === $text ? null : $text, publishedAt: $date);
    }

    public function siteTitle(string $page): string
    {
        $page = $this->html->withoutComments($page);

        return $this->html->text($this->meta($page)['og:site_name'] ?? $this->pageTitle($page));
    }

    /** @return string two letters, or nothing */
    public function language(string $page): string
    {
        $tag = $this->html->find(substr($page, 0, 10_000), ['html'])[0] ?? ['attributes' => []];

        return strtolower(substr($tag['attributes']['lang'] ?? '', 0, 2));
    }

    /** The page reserves its rights against text and data mining, or refuses AI tools. */
    public function refuses(WebResponse $response): bool
    {
        $meta = $this->meta($this->html->withoutComments($response->content));

        return '1' === trim($response->header('tdm-reservation') ?: ($meta['tdm-reservation'] ?? ''))
            || 1 === preg_match('/\bnoai\b/i', $response->header('x-robots-tag').' '.($meta['robots'] ?? '').' '.($meta[strtolower(WebClient::NAME)] ?? ''))
            || 1 === preg_match('/\bai-input\s*=\s*no\b/i', $response->header('content-signal'));
    }

    /** @return array<string, string> the first value of each, by its name in lower case */
    private function meta(string $page): array
    {
        $meta = [];
        foreach ($this->html->find($page, ['meta']) as ['attributes' => $attributes]) {
            $name = strtolower($attributes['property'] ?? $attributes['name'] ?? $attributes['itemprop'] ?? '');

            if ('' !== $name && '' !== trim($attributes['content'] ?? '')) {
                $meta[$name] ??= trim($attributes['content']);
            }
        }

        return $meta;
    }

    private function pageTitle(string $page): string
    {
        return $this->html->blocks($page, 'title')[0] ?? '';
    }

    /** @return array{datePublished?: string, headline?: string, articleBody?: string} what the page says about itself to search engines */
    private function structuredArticle(string $page): array
    {
        preg_match_all('~<script\s[^<>]*+>~i', $page, $scripts, PREG_OFFSET_CAPTURE);
        $data = array_filter($scripts[0], static fn (array $script): bool => false !== stripos((string) $script[0], 'ld+json'));
        foreach (array_slice($data, 0, self::MAX_JSON_BLOCKS) as [$tag, $offset]) {
            $start = $offset + strlen($tag);
            $end = stripos($page, '</script', $start);

            if (false === $end || $end - $start > self::MAX_JSON_BYTES) {
                continue;
            }
            $article = $this->findArticle(json_decode(trim(substr($page, $start, $end - $start)), true, 32));

            if (null !== $article) {
                return $article;
            }
        }

        return [];
    }

    /** @return array{datePublished?: string, headline?: string, articleBody?: string}|null */
    private function findArticle(mixed $node): ?array
    {
        if (!is_array($node)) {
            return null;
        }

        if ([] !== array_intersect((array) ($node['@type'] ?? []), self::ARTICLE_TYPES) && is_string($node['datePublished'] ?? null)) {
            $article = ['datePublished' => $node['datePublished']];
            foreach (['headline', 'articleBody'] as $field) {
                if (is_string($node[$field] ?? null) && '' !== trim($node[$field])) {
                    $article[$field] = $node[$field];
                }
            }

            return $article;
        }
        // The articles that a list quotes are not the page itself.
        foreach (array_is_list($node) ? $node : [$node['@graph'] ?? null, $node['mainEntity'] ?? null] as $child) {
            $article = $this->findArticle($child);

            if (null !== $article) {
                return $article;
            }
        }

        return null;
    }

    private function visibleDate(string $page): ?DateTimeImmutable
    {
        // Several articles on one page: it is a list.
        $articles = $this->html->blocks($page, 'article');

        if (1 < count($articles)) {
            return null;
        }
        foreach ($this->html->find($articles[0] ?? $page, ['time']) as ['attributes' => $attributes]) {
            $date = $this->date($attributes['datetime'] ?? null);

            if ($date instanceof DateTimeImmutable) {
                return $date;
            }
        }

        return null;
    }

    private function date(?string $date): ?DateTimeImmutable
    {
        if (null === $date || 1 !== preg_match('/^\s*\d{4}-\d{2}-\d{2}/', $date)) {
            return null;
        }

        try {
            $parsed = new DateTimeImmutable(trim($date), new DateTimeZone('UTC'))->setTimezone(new DateTimeZone('UTC'));
        } catch (Exception) {
            return null;
        }

        return $parsed > new DateTimeImmutable('+1 day') ? null : $parsed;
    }

    /** @return string safe HTML, as the content of a feed would be */
    private function paragraphs(string $page, string $body): string
    {
        foreach (self::NOT_TEXT as $name) {
            $page = $this->html->withoutBlock($page, $name);
        }
        $best = [];
        foreach ([$this->html->blocks($page, 'article'), $this->html->blocks($page, 'main'), [$page]] as $regions) {
            foreach ($regions as $region) {
                $paragraphs = $this->texts($region);

                if ($this->length($paragraphs) > $this->length($best)) {
                    $best = $paragraphs;
                }
            }

            if ($this->length($best) >= self::ENOUGH_TEXT) {
                break;
            }
        }
        $body = $this->html->text($body);

        if (mb_strlen($body) > $this->length($best)) {
            $best = [$body];
        }
        $kept = '';
        foreach ($best as $paragraph) {
            if (mb_strlen($kept) >= self::MAX_TEXT) {
                break;
            }
            $kept .= '<p>'.htmlspecialchars(mb_substr($paragraph, 0, self::MAX_TEXT), ENT_QUOTES).'</p>';
        }

        return $kept;
    }

    /** @return list<string> */
    private function texts(string $html): array
    {
        $texts = [];
        // Text, tag, text, tag: what follows an opening tag is a paragraph, even when nothing closes it.
        $parts = preg_split('~(</?p(?:\s[^<>]*+)?>)~i', $html, flags: PREG_SPLIT_DELIM_CAPTURE) ?: [];
        foreach ($parts as $index => $part) {
            if (1 === $index % 2 && !str_starts_with($part, '</')) {
                $text = $this->html->text($parts[$index + 1] ?? '');

                if (mb_strlen($text) >= self::SHORTEST_PARAGRAPH && !in_array($text, $texts, true)) {
                    $texts[] = $text;
                }
            }

            if (200 === count($texts)) {
                break;
            }
        }

        return $texts;
    }

    /** @param list<string> $texts */
    private function length(array $texts): int
    {
        return array_sum(array_map(mb_strlen(...), $texts));
    }
}
