<?php

declare(strict_types=1);

namespace App\Domain\Digest\Port;

use App\Domain\Digest\DTO\Reader;
use RuntimeException;

interface DigestIntelligenceInterface
{
    public function configured(): bool;

    /**
     * How useful each article is to this reader.
     *
     * @param list<array{title: string, text: string}> $articles
     *
     * @return list<float> scores in the same order, higher is more useful, 0 for an article nobody judged. Never fails: without an answer, all scores are 0
     */
    public function rate(array $articles, Reader $reader): array;

    /**
     * @param list<array{title: string, text: string}> $articles
     * @param string $locale language of the summaries, 'fr' or 'en'
     *
     * @throws RuntimeException when the provider answered for none of the articles
     *
     * @return list<string|null> plain text in the same order, null when an article got no usable summary
     */
    public function summarize(array $articles, string $locale): array;
}
