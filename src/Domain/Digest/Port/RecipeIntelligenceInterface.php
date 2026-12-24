<?php

declare(strict_types=1);

namespace App\Domain\Digest\Port;

use App\Domain\Digest\DTO\DigestRecipe;
use RuntimeException;

interface RecipeIntelligenceInterface
{
    /**
     * Turn the words of a reader into settings.
     *
     * @throws RuntimeException when the provider gives no usable answer
     */
    public function interpret(string $words): DigestRecipe;

    /**
     * @param list<string> $topics
     *
     * @return list<string> the topics this article is mainly about; empty when the provider fails
     */
    public function matchingTopics(string $title, string $text, array $topics): array;
}
