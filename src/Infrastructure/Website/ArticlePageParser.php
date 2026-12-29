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

use const PHP_INT_MAX;
use const PREG_OFFSET_CAPTURE;
use const PREG_SET_ORDER;
use const PREG_SPLIT_DELIM_CAPTURE;
use const PREG_UNMATCHED_AS_NULL;

use function sprintf;
use function strlen;

/** Finds the title, the date and the text of an article in its page. */
final readonly class ArticlePageParser
{
    private const array ARTICLE_TYPES = ['Article', 'NewsArticle', 'BlogPosting', 'TechArticle', 'ReportageNewsArticle', 'AnalysisNewsArticle', 'OpinionNewsArticle', 'ReviewNewsArticle', 'ScholarlyArticle', 'Report', 'LiveBlogPosting'];

    private const array NOT_ARTICLE_TYPES = ['category', 'object', 'product', 'profile'];

    private const array NOT_TEXT = ['script', 'style', 'noscript', 'svg', 'nav', 'header', 'footer', 'aside', 'figure', 'template', 'button'];

    private const int MAX_JSON_BLOCKS = 10;

    private const int MAX_JSON_BYTES = 500_000;

    /** Below that, a block is an extract or a menu. */
    private const int ENOUGH_TEXT = 300;

    private const int SHORTEST_PARAGRAPH = 25;

    /** Outside a paragraph, shorter texts are mostly buttons and links. */
    private const int SHORTEST_BLOCK = 60;

    private const int MAX_BLOCKS = 5000;

    private const int MAX_TEXT = 20_000;

    /** Without a date, the text has to be longer to tell an article from another page. */
    private const int ENOUGH_TEXT_WITHOUT_DATE = 600;

    /** How far from the title, in characters, a date in plain words is still the one of the article. */
    private const int DATE_DISTANCE = 140;

    private const int NEAR_TITLE_BYTES = 10_000;

    private const array MONTHS = ['jan' => 1, 'fev' => 2, 'feb' => 2, 'mar' => 3, 'avr' => 4, 'apr' => 4, 'mai' => 5, 'may' => 5, 'juin' => 6, 'jun' => 6, 'juil' => 7, 'jul' => 7, 'aou' => 8, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

    private const string WRITTEN_DATE = '~\b(?:(?<day>\d{1,2})(?:er|st|nd|rd|th)?\s(?<month>\p{L}{3,9})\.?,?\s(?<year>\d{4})|(?<month2>\p{L}{3,9})\.?\s(?<day2>\d{1,2})(?:st|nd|rd|th)?,?\s(?<year2>\d{4})|(?<day3>\d{1,2})[/.](?<month3>\d{1,2})[/.](?<year3>\d{4}))\b~u';

    /** What comes just before the date of a change, not of the publication. */
    private const string CHANGE = '~(?:updated?|review|à jour|vérifi|actualis|modifi)[^.]{0,20}$~iu';

    private const string PUBLICATION = '~(?:publi|posted|mis en ligne)[^.]{0,20}$~iu';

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

        if ('' === $title) {
            return null;
        }
        $text = $this->paragraphs($page, $data['articleBody'] ?? '');
        // The less a page says about itself, the more it has to look like an article.
        $length = 'article' === $type ? PHP_INT_MAX : mb_strlen($text);

        if (!$date instanceof DateTimeImmutable) {
            // The date next to the title of a category is the one of its first article.
            if ($length < self::ENOUGH_TEXT || in_array($type, self::NOT_ARTICLE_TYPES, true)) {
                return null;
            }
            $date = $this->writtenDate($page);

            if (!$date instanceof DateTimeImmutable && $length < self::ENOUGH_TEXT_WITHOUT_DATE) {
                return null;
            }
        }

        if (mb_strlen($text) < self::ENOUGH_TEXT) {
            $text = $this->longer($text, $this->blocksOfText($page));
        }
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

    /** @return list<string> as written in the page, without its menus */
    public function links(string $page): array
    {
        $page = $this->html->withoutComments($page);
        foreach (['script', 'style', 'noscript', 'template', 'svg', 'nav', 'footer'] as $name) {
            $page = $this->html->withoutBlock($page, $name);
        }

        return array_values(array_filter(array_map(static fn (array $tag): string => $tag['attributes']['href'] ?? '', $this->html->find($page, ['a']))));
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

                // Some sites say "website" on every page, then "article" on those that are.
                if ('og:type' === $name && 'article' === strtolower(trim($attributes['content']))) {
                    $meta[$name] = 'article';
                }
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

    /** "21 December 2026" just below the title, or "Published on 21 December 2026" just above. */
    private function writtenDate(string $page): ?DateTimeImmutable
    {
        $isEnglish = 'en' === $this->language($page);
        foreach (['script', 'style', 'nav'] as $name) {
            $page = $this->html->withoutBlock($page, $name);
        }
        $start = stripos($page, '<h1');
        $end = stripos($page, '</h1>');

        if (false === $start || false === $end) {
            return null;
        }
        $above = $this->spacedText(substr($page, max(0, $start - self::NEAR_TITLE_BYTES), min($start, self::NEAR_TITLE_BYTES)));
        $below = $this->spacedText(substr($page, $end + 5, self::NEAR_TITLE_BYTES));
        $dates = [
            ...$this->writtenDates(mb_substr($below, 0, self::DATE_DISTANCE), $isEnglish, static fn (string $before): bool => 1 !== preg_match(self::CHANGE, $before)),
            ...$this->writtenDates(mb_substr($above, -self::DATE_DISTANCE), $isEnglish, static fn (string $before): bool => 1 === preg_match(self::PUBLICATION, $before)),
        ];

        return $dates[0] ?? null;
    }

    /** A space between two tags keeps "3 min" and "21 December" apart. */
    private function spacedText(string $html): string
    {
        return $this->html->text(str_replace('<', ' <', mb_scrub($html, 'UTF-8')));
    }

    /**
     * @param callable(string): bool $isRight given what comes before the date
     *
     * @return list<DateTimeImmutable>
     */
    private function writtenDates(string $text, bool $isEnglish, callable $isRight): array
    {
        $found = [];
        preg_match_all(self::WRITTEN_DATE, $text, $dates, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        foreach ($dates as $date) {
            $isNumbers = null !== $date['day3'][0];
            $month = $isNumbers ? (int) $date['month3'][0] : $this->month($date['month'][0] ?? $date['month2'][0] ?? '');
            $day = (int) ($date['day'][0] ?? $date['day2'][0] ?? $date['day3'][0]);
            $year = (int) ($date['year'][0] ?? $date['year2'][0] ?? $date['year3'][0]);

            // "03/04/2026" is in March or in April, depending on the country.
            if (($isNumbers && $isEnglish) || !checkdate($month, $day, $year) || !$isRight(substr($text, 0, $date[0][1]))) {
                continue;
            }
            $day = $this->date(sprintf('%04d-%02d-%02d', $year, $month, $day));

            if ($day instanceof DateTimeImmutable) {
                $found[] = $day;
            }
        }

        return $found;
    }

    private function month(string $name): int
    {
        $name = strtr(mb_strtolower($name), ['é' => 'e', 'û' => 'u']);

        return self::MONTHS[substr($name, 0, 4)] ?? self::MONTHS[substr($name, 0, 3)] ?? 0;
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

        return $this->paragraphsOf($best);
    }

    /** For the sites that do not use paragraphs: any long text below the title. Too vague to tell an article from another page. */
    private function blocksOfText(string $page): string
    {
        $title = stripos($page, '</h1>');

        if (false === $title) {
            return '';
        }
        $page = substr($page, $title);
        foreach (self::NOT_TEXT as $name) {
            $page = $this->html->withoutBlock($page, $name);
        }
        $blocks = [];
        foreach (preg_split('~</?(?:p|div|section|li|td|h[1-6]|br)(?:\s[^<>]*+)?/?>~i', $page, self::MAX_BLOCKS) ?: [] as $block) {
            $text = $this->html->text($block);

            if (mb_strlen($text) >= self::SHORTEST_BLOCK) {
                $blocks[$text] = $text;
            }
        }

        return $this->paragraphsOf($blocks);
    }

    private function longer(string $one, string $other): string
    {
        return mb_strlen($other) > mb_strlen($one) ? $other : $one;
    }

    /** @param array<string> $paragraphs */
    private function paragraphsOf(array $paragraphs): string
    {
        $kept = '';
        foreach ($paragraphs as $paragraph) {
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
