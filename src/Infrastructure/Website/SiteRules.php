<?php

declare(strict_types=1);

namespace App\Infrastructure\Website;

use function array_slice;
use function count;

use Exception;

use function in_array;
use function is_array;
use function is_string;

use const JSON_THROW_ON_ERROR;
use const PHP_URL_PATH;
use const PHP_URL_QUERY;

use function strlen;

/** What a site allows to robots, from its robots.txt and its tdmrep.json (reservation of rights for text and data mining). */
final readonly class SiteRules
{
    private const int MAX_LINES = 5000;

    /** @var list<array{isAllowed: bool, pattern: string}> */
    private array $rules;

    /** @var list<string> */
    public array $sitemaps;

    /** The site refuses that an AI answers from its content, which a summary does. */
    public bool $refusesAi;

    /** @var list<string> */
    private array $reserved;

    public function __construct(string $robots, string $reservations = '')
    {
        $groups = [];
        $agents = [];
        $isListingAgents = false;
        $sitemaps = [];
        foreach (array_slice(preg_split('/\R/', $robots) ?: [], 0, self::MAX_LINES) as $line) {
            $parts = explode(':', explode('#', $line, 2)[0], 2);

            if (2 !== count($parts)) {
                continue;
            }
            [$field, $value] = [strtolower(trim($parts[0])), trim($parts[1])];

            if ('sitemap' === $field) {
                $sitemaps[] = $value;
            } elseif ('user-agent' === $field) {
                $agents = $isListingAgents ? [...$agents, strtolower($value)] : [strtolower($value)];
                $isListingAgents = true;
                $groups[strtolower($value)] ??= [];
            } elseif (in_array($field, ['allow', 'disallow', 'content-signal'], true)) {
                $isListingAgents = false;
                foreach ($agents as $agent) {
                    $groups[$agent][] = [$field, $value];
                }
            }
        }
        $lines = $groups[strtolower(WebClient::NAME)] ?? $groups['*'] ?? [];
        $rules = [];
        $refusesAi = false;
        foreach ($lines as [$field, $value]) {
            if ('content-signal' === $field) {
                $refusesAi = $refusesAi || 1 === preg_match('/(?:^|,)\s*ai-input\s*=\s*no\b/i', $value);
            } elseif ('' !== $value) {
                $rules[] = ['isAllowed' => 'allow' === $field, 'pattern' => $value];
            }
        }
        $this->rules = $rules;
        $this->sitemaps = array_values(array_unique($sitemaps));
        $this->refusesAi = $refusesAi;
        $this->reserved = $this->reserved($reservations);
    }

    public function allows(string $url): bool
    {
        $path = parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);
        $path = (is_string($path) ? $path : '/').(is_string($query) ? '?'.$query : '');

        foreach ($this->reserved as $pattern) {
            if ($this->matches($pattern, $path)) {
                return false;
            }
        }
        $isAllowed = true;
        $longest = -1;
        // The most precise rule wins, and between two equal ones the one that allows.
        foreach ($this->rules as ['isAllowed' => $rule, 'pattern' => $pattern]) {
            $length = strlen($pattern);

            if (($length > $longest || ($length === $longest && $rule)) && $this->matches($pattern, $path)) {
                [$isAllowed, $longest] = [$rule, $length];
            }
        }

        return $isAllowed;
    }

    /** "*" is anything and a final "$" is the end. No regular expression: the pattern comes from the site. */
    private function matches(string $pattern, string $path): bool
    {
        $isAnchored = str_ends_with($pattern, '$');
        $parts = explode('*', $isAnchored ? substr($pattern, 0, -1) : $pattern);
        $first = array_shift($parts);

        if (!str_starts_with($path, $first)) {
            return false;
        }
        $position = strlen($first);

        if ([] === $parts) {
            return !$isAnchored || strlen($path) === $position;
        }
        $last = $isAnchored ? array_pop($parts) : '';
        foreach ($parts as $part) {
            $found = strpos($path, $part, $position);

            if (false === $found) {
                return false;
            }
            $position = $found + strlen($part);
        }

        return strlen($path) - $position >= strlen($last) && str_ends_with($path, $last);
    }

    /** @return list<string> */
    private function reserved(string $json): array
    {
        try {
            $entries = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (Exception) {
            return [];
        }
        $reserved = [];
        foreach (is_array($entries) ? array_slice($entries, 0, self::MAX_LINES) : [] as $entry) {
            if (is_array($entry) && is_string($entry['location'] ?? null) && in_array($entry['tdm-reservation'] ?? 0, [1, '1'], true)) {
                $reserved[] = $entry['location'];
            }
        }

        return $reserved;
    }
}
