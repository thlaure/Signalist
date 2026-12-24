<?php

declare(strict_types=1);

namespace App\Domain\Digest\DTO;

use function array_slice;
use function in_array;
use function is_array;
use function is_int;
use function is_string;

/**
 * How someone wants their digest: their own words, and the few settings read from them.
 * The words never reach the prompt that writes the summaries. Only these bounded settings do.
 */
final readonly class DigestRecipe
{
    /** Two sentences, the main one only, or plain words for a beginner. */
    public const array STYLES = ['normal', 'short', 'simple'];

    public const int MAX_TOPICS = 5;

    private const int MAX_TOPIC_CHARACTERS = 40;

    private const int MAX_ARTICLES = 8;

    /**
     * @param list<string> $avoid topics to leave out
     * @param list<string> $prefer topics to put first
     */
    private function __construct(public string $words, public ?int $maxArticles, public array $avoid, public array $prefer, public string $style)
    {
    }

    /** Anything out of bounds is dropped: the values come from a language model or from the database. */
    public static function create(string $words, mixed $maxArticles, mixed $avoid, mixed $prefer, mixed $style): self
    {
        $avoid = self::topics($avoid);

        return new self(
            $words,
            is_int($maxArticles) && $maxArticles >= 1 && $maxArticles <= self::MAX_ARTICLES ? $maxArticles : null,
            $avoid,
            array_values(array_diff(self::topics($prefer), $avoid)),
            is_string($style) && in_array($style, self::STYLES, true) ? $style : 'normal',
        );
    }

    /** @param array<string, mixed>|null $data */
    public static function fromArray(?array $data): ?self
    {
        return null === $data ? null : self::create(is_string($data['words'] ?? null) ? $data['words'] : '', $data['maxArticles'] ?? null, $data['avoid'] ?? null, $data['prefer'] ?? null, $data['style'] ?? null);
    }

    /** @return array{words: string, maxArticles: ?int, avoid: list<string>, prefer: list<string>, style: string} */
    public function toArray(): array
    {
        return ['words' => $this->words, 'maxArticles' => $this->maxArticles, 'avoid' => $this->avoid, 'prefer' => $this->prefer, 'style' => $this->style];
    }

    /** Nothing in the words matched a setting. */
    public function changesNothing(): bool
    {
        return null === $this->maxArticles && !$this->hasTopics() && 'normal' === $this->style;
    }

    public function hasTopics(): bool
    {
        return [] !== $this->avoid || [] !== $this->prefer;
    }

    /** @return list<string> */
    private static function topics(mixed $topics): array
    {
        $clean = array_map(
            static fn (mixed $topic): string => is_string($topic) ? mb_strtolower(trim(preg_replace('/[^\p{L}\p{N}.+#&\'’-]+/u', ' ', $topic) ?? '')) : '',
            is_array($topics) ? $topics : [],
        );

        return array_slice(array_values(array_unique(array_filter($clean, static fn (string $topic): bool => '' !== $topic && mb_strlen($topic) <= self::MAX_TOPIC_CHARACTERS))), 0, self::MAX_TOPICS);
    }
}
