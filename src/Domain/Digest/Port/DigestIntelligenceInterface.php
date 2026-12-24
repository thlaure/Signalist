<?php

declare(strict_types=1);

namespace App\Domain\Digest\Port;

use RuntimeException;

interface DigestIntelligenceInterface
{
    public function configured(): bool;

    /**
     * @param list<array{title: string, text: string}> $articles
     * @param string $locale language of the summaries, 'fr' or 'en'
     * @param string $style one of DigestRecipe::STYLES
     *
     * @throws RuntimeException when the provider answered for none of the articles
     *
     * @return list<string|null> plain text in the same order, null when an article got no usable summary
     */
    public function summarize(array $articles, string $locale, string $style = 'normal'): array;
}
