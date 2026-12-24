<?php

declare(strict_types=1);

namespace App\Domain\Digest\Service;

use App\Domain\Digest\DTO\DigestRecipe;
use App\Domain\Digest\DTO\SelectedArticle;
use App\Domain\Digest\Port\RecipeIntelligenceInterface;
use App\Entity\WeeklyDigest;

use function array_slice;

/** Picks the articles of an edition the way its readers asked for. */
final readonly class RecipeArticles
{
    /** Spare articles, to replace those left out. */
    private const int CANDIDATES_PER_PLACE = 2;

    public function __construct(private ArticleSelector $selector, private RecipeIntelligenceInterface $ai, private DigestLimits $limits)
    {
    }

    /** @return array{kept: list<SelectedArticle>, leftOut: list<SelectedArticle>} */
    public function select(WeeklyDigest $digest, ?DigestRecipe $recipe, bool $includeQuoted = false): array
    {
        $places = min($recipe->maxArticles ?? $this->limits->articlesPerDigest, $this->limits->articlesPerDigest);

        if (!$recipe instanceof DigestRecipe || !$recipe->hasTopics()) {
            return ['kept' => $this->selector->select($digest, $places, includeQuoted: $includeQuoted), 'leftOut' => []];
        }
        $first = $others = $leftOut = [];
        $candidates = $this->selector->select($digest, $this->limits->articlesPerDigest * self::CANDIDATES_PER_PLACE, $this->limits->articlesPerSource * self::CANDIDATES_PER_PLACE, $includeQuoted);
        foreach ($candidates as $article) {
            $topics = $this->ai->matchingTopics($article->promptTitle, $article->promptText, [...$recipe->avoid, ...$recipe->prefer]);

            match (true) {
                [] !== array_intersect($topics, $recipe->avoid) => $leftOut[] = $article,
                [] !== array_intersect($topics, $recipe->prefer) => $first[] = $article,
                default => $others[] = $article,
            };
        }

        return ['kept' => array_slice($this->share([...$first, ...$others]), 0, $places), 'leftOut' => $leftOut];
    }

    /**
     * A source never takes more places than in a digest without a recipe.
     *
     * @param list<SelectedArticle> $articles
     *
     * @return list<SelectedArticle>
     */
    private function share(array $articles): array
    {
        $places = [];

        return array_values(array_filter($articles, function (SelectedArticle $article) use (&$places): bool {
            $feed = $article->feedId->toRfc4122();
            $places[$feed] = ($places[$feed] ?? 0) + 1;

            return $places[$feed] <= $this->limits->articlesPerSource;
        }));
    }
}
