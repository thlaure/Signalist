<?php

declare(strict_types=1);

namespace App\Infrastructure\Website;

use App\Domain\Feed\DTO\Website;
use App\Domain\Feed\DTO\WebsitePage;
use App\Domain\Feed\Exception\NoFeedFoundException;
use App\Domain\Feed\Exception\WebsiteRefusesException;
use App\Domain\Feed\Port\WebsiteReaderInterface;
use App\Infrastructure\RSS\RssFetchedArticle;

use const ARRAY_FILTER_USE_KEY;

use function array_slice;
use function count;

use DateTimeImmutable;

use function dirname;
use function in_array;
use function is_string;

use const PHP_URL_HOST;
use const PHP_URL_PATH;
use const PHP_URL_SCHEME;
use const PHP_URL_USER;

use RuntimeException;

use function strlen;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;
use Uri\WhatWg\Url;

final readonly class HttpWebsiteReader implements WebsiteReaderInterface
{
    private const array FEEDS = ['feed', 'rss.xml', 'atom.xml', 'feed.xml', 'index.xml'];

    private const array SITEMAPS = ['/sitemap.xml', '/sitemap_index.xml', '/wp-sitemap.xml'];

    /** A list of lists can name hundreds of them. */
    private const int MAX_SITEMAPS_READ = 6;

    private const int MAX_PAGES = 100;

    private const int MAX_LINKS = 200;

    /** Files, lists of articles, and pages that every site has. */
    private const string NOT_ARTICLES = '~\.(?:pdf|jpe?g|png|gif|svg|webp|zip|mp[34]|docx?|xlsx?|pptx?|xml|ics)$|/(?:tags?|topics?|categor(?:y|ies|ie)|authors?|auteurs?|page|rss|feed|search|recherche|log-?in|sign-?in|sign-?up|contact|legal|privacy|terms|cookies|mentions-legales)(?:/|$)~i';

    /** "/three-word-title", or a number long enough to be an article or a date. */
    private const string TITLE_IN_ADDRESS = '~[^/-]-[^/-]+-[^/-][^/]*/?$|\d{4}~';

    private const int MAX_RULES_BYTES = 512 * 1024;

    private const int MAX_PAGE_BYTES = 4 * 1024 * 1024;

    private const int MAX_SITEMAP_BYTES = 10 * 1024 * 1024;

    private WebClient $web;

    public function __construct(HttpClientInterface $httpClient, private ArticlePageParser $pages = new ArticlePageParser(), private SitemapParser $sitemaps = new SitemapParser())
    {
        $this->web = new WebClient($httpClient);
    }

    public function likelyFeeds(string $url): array
    {
        $rules = $this->rules($url);

        // open() then says why.
        if ($rules->refusesAi) {
            return [];
        }
        $feeds = [];
        foreach (array_unique([$this->section($url), '/']) as $directory) {
            foreach (self::FEEDS as $name) {
                $feeds[] = $this->address($url, $directory.$name);
            }
        }

        return array_values(array_filter($feeds, $rules->allows(...)));
    }

    public function open(string $url): Website
    {
        [$rules, $home] = $this->visit($url);
        $pages = $this->listedPages($home->url, $rules, $this->pages->language($home->content));

        return $this->website($home, $rules, $pages, 'The site has no dated list of its pages.');
    }

    public function links(string $url): Website
    {
        [$rules, $home] = $this->visit($url);

        return $this->website($home, $rules, $this->linkedPages($home), 'The page has no link to an article.');
    }

    public function article(string $url): ?RssFetchedArticle
    {
        $page = $this->web->get($url, self::MAX_PAGE_BYTES);

        if ($this->pages->refuses($page)) {
            throw new WebsiteRefusesException('The page does not want to be read.');
        }

        // Old addresses often lead to the home page, or to another site.
        return $this->isSameSite($page->url, $url) && '/' !== $this->path($page->url) ? $this->pages->article($this->utf8($page), $url) : null;
    }

    /** @return array{SiteRules, WebResponse} */
    private function visit(string $url): array
    {
        $rules = $this->rules($url);

        if ($rules->refusesAi || !$rules->allows($url)) {
            throw new WebsiteRefusesException('The site does not want to be read.');
        }
        $home = $this->web->get($url, self::MAX_PAGE_BYTES);

        if ($this->pages->refuses($home)) {
            throw new WebsiteRefusesException('The page does not want to be read.');
        }

        return [$rules, $home];
    }

    /** @param list<WebsitePage> $pages */
    private function website(WebResponse $home, SiteRules $rules, array $pages, string $reasonWhenEmpty): Website
    {
        if ([] === $pages) {
            throw new NoFeedFoundException($reasonWhenEmpty);
        }
        $allowed = array_values(array_filter($pages, static fn (WebsitePage $page): bool => $rules->allows($page->url)));

        if ([] === $allowed) {
            throw new WebsiteRefusesException('The site does not want its pages to be read.');
        }
        $title = $this->pages->siteTitle($this->utf8($home));

        return new Website('' === $title ? $this->host($home->url) : $title, $allowed);
    }

    /** @return list<WebsitePage> those of the section, or else those whose address looks like a title */
    private function linkedPages(WebResponse $home): array
    {
        $section = $this->section($home->url);
        $titled = [];
        $inSection = [];
        foreach ($this->pages->links($home->content) as $link) {
            $url = Url::parse(trim($link), Url::parse($home->url))?->withFragment(null)->toAsciiString() ?? '';
            $path = $this->path($url);

            if ('' === $url || !$this->isSameSite($url, $home->url) || rtrim($path, '/') === rtrim($this->path($home->url), '/') || 1 === preg_match(self::NOT_ARTICLES, $path)) {
                continue;
            }

            if (1 === preg_match(self::TITLE_IN_ADDRESS, $path)) {
                $titled[$url] = new WebsitePage($url);
            }

            if ('/' !== $section && str_starts_with($path, $section)) {
                $inSection[$url] = new WebsitePage($url);
            }
        }

        return array_slice(array_values([] === $inSection ? $titled : [...array_intersect_key($inSection, $titled), ...array_diff_key($inSection, $titled)]), 0, self::MAX_LINKS);
    }

    /** A site without rules allows everything. One that cannot give them right now does not. */
    private function rules(string $url): SiteRules
    {
        $reservations = '';

        try {
            $reservations = $this->web->get($this->address($url, '/.well-known/tdmrep.json'), self::MAX_RULES_BYTES)->content;
        } catch (Throwable) {
            // Very few sites have this file.
        }

        try {
            return new SiteRules($this->web->get($this->address($url, '/robots.txt'), self::MAX_RULES_BYTES)->content, $reservations);
        } catch (RuntimeException $e) {
            if ($e->getCode() < 400 || $e->getCode() >= 500) {
                throw $e;
            }

            return new SiteRules('', $reservations);
        }
    }

    /** @return list<WebsitePage> of the section that this address shows, newest first */
    private function listedPages(string $url, SiteRules $rules, string $language): array
    {
        $waiting = [] === $rules->sitemaps ? array_map(fn (string $path): string => $this->address($url, $path), self::SITEMAPS) : $rules->sitemaps;
        $read = [];
        $found = [];
        while ([] !== $waiting && count($read) < self::MAX_SITEMAPS_READ) {
            $address = array_shift($waiting);

            if (in_array($address, $read, true)) {
                continue;
            }
            $read[] = $address;

            try {
                $sitemap = $this->sitemaps->parse($this->sitemap($address));
            } catch (Throwable) {
                continue;
            }
            foreach ($sitemap['pages'] as $page) {
                if ($this->isSameSite($page->url, $url) && '/' !== $this->path($page->url) && $this->path($page->url) !== $this->path($url) && 1 !== preg_match(self::NOT_ARTICLES, $this->path($page->url))) {
                    $found[$page->url] ??= $page;
                }
            }
            $waiting = [...$this->mostPromisingFirst($sitemap['sitemaps'], $this->section($url)), ...$waiting];

            // The usual addresses give the same list: one is enough.
            if ([] === $rules->sitemaps && [] !== $found && [] === $sitemap['sitemaps']) {
                $waiting = array_values(array_diff($waiting, array_map(fn (string $path): string => $this->address($url, $path), self::SITEMAPS)));
            }
        }
        $section = $this->section($url);
        $inSection = array_filter($found, fn (WebsitePage $page): bool => str_starts_with($this->path($page->url), $section));
        // A whole site mixes its languages. A section is already in one of them.
        $pages = [] === $inSection || '/' === $section ? $this->inOneLanguage($found, $section, $language) : array_values($inSection);
        usort($pages, static fn (WebsitePage $a, WebsitePage $b): int => $b->changedAt <=> $a->changedAt);

        return array_slice($pages, 0, self::MAX_PAGES);
    }

    /**
     * "/es/blog/hello" and "/fr/blog/hello" are the same article: keep the one in the language of the page.
     *
     * @param array<string, WebsitePage> $pages
     *
     * @return list<WebsitePage>
     */
    private function inOneLanguage(array $pages, string $section, string $language): array
    {
        $kept = [];
        $isExact = [];
        foreach ($pages as $page) {
            $path = $this->path($page->url);
            $hasLanguage = 1 === preg_match('~^/([a-z]{2})(?:-[a-z]{2,4})?/~i', $path, $prefix);
            $common = $hasLanguage ? substr($path, strlen($prefix[0]) - 1) : $path;
            $isRight = !$hasLanguage || strtolower($prefix[1]) === $language;

            if (!isset($kept[$common]) || ($isRight && !$isExact[$common])) {
                [$kept[$common], $isExact[$common]] = [$page, $isRight];
            }
        }
        $inSection = array_filter($kept, static fn (string $path): bool => str_starts_with($path, $section), ARRAY_FILTER_USE_KEY);

        return array_values($inSection);
    }

    /**
     * @param list<array{url: string, changedAt: ?DateTimeImmutable}> $sitemaps
     *
     * @return list<string>
     */
    private function mostPromisingFirst(array $sitemaps, string $section): array
    {
        $words = array_filter(explode('/', $section));
        $score = static fn (string $url): int => (int) preg_match('/news|post|article|blog|actu/i', $url) - (int) preg_match('/categor|tag|author|image|video|product/i', $url)
            + count(array_filter($words, static fn (string $word): bool => false !== stripos($url, $word)));
        usort($sitemaps, static fn (array $a, array $b): int => [$score($b['url']), $b['changedAt']] <=> [$score($a['url']), $a['changedAt']]);

        return array_slice(array_column($sitemaps, 'url'), 0, self::MAX_SITEMAPS_READ);
    }

    private function sitemap(string $url): string
    {
        $content = $this->web->get($url, self::MAX_SITEMAP_BYTES)->content;

        if (!str_starts_with($content, "\x1f\x8b")) {
            return $content;
        }
        // Stops at the limit: a small file can hide a huge one.
        $xml = @gzdecode($content, self::MAX_SITEMAP_BYTES);

        return false === $xml ? throw new RuntimeException('The list of pages is damaged or too long.') : $xml;
    }

    private function utf8(WebResponse $page): string
    {
        $found = preg_match('/charset\s*=\s*["\']?([\w-]+)/i', $page->header('content-type').' '.substr($page->content, 0, 2048), $charset);
        $encoding = 1 === $found ? strtoupper($charset[1]) : 'UTF-8';
        $known = array_map(strtoupper(...), mb_list_encodings());

        return mb_scrub('UTF-8' !== $encoding && in_array($encoding, $known, true) ? (string) mb_convert_encoding($page->content, 'UTF-8', $encoding) : $page->content, 'UTF-8');
    }

    /** "/blog/" for "/blog", and for "/blog/index.html". */
    private function section(string $url): string
    {
        $path = $this->path($url);

        if (str_ends_with($path, '/')) {
            return $path;
        }

        return str_contains(basename($path), '.') ? rtrim(dirname($path), '/').'/' : $path.'/';
    }

    private function path(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && '' !== $path ? $path : '/';
    }

    private function host(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) ? (string) preg_replace('/^www\./', '', strtolower($host)) : '';
    }

    private function isSameSite(string $url, string $other): bool
    {
        return in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) && null === parse_url($url, PHP_URL_USER) && $this->host($url) === $this->host($other);
    }

    private function address(string $url, string $path): string
    {
        return Url::parse($path, Url::parse($url))?->toAsciiString() ?? throw new RuntimeException('The address is not readable.');
    }
}
