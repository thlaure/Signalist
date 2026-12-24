<?php

declare(strict_types=1);

namespace App\Domain\Digest\MessageHandler;

use App\Domain\Digest\DTO\DigestRecipe;
use App\Domain\Digest\DTO\SelectedArticle;
use App\Domain\Digest\Message\PreviewRecipeMessage;
use App\Domain\Digest\Port\DigestIntelligenceInterface;
use App\Domain\Digest\Port\RecipeIntelligenceInterface;
use App\Domain\Digest\Service\RecipeArticles;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Entity\RecipeDraft;
use App\Entity\WeeklyDigest;
use App\Infrastructure\Async\JobLock;

use function array_slice;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;
use Throwable;

/** Reads the words of a draft, then shows what the digest would look like with recent articles. Sends nothing. */
#[AsMessageHandler]
final readonly class PreviewRecipeMessageHandler
{
    /** Enough to judge the style. The others are listed by title. */
    private const int SUMMARIES = 3;

    public function __construct(private EntityManagerInterface $em, private JobLock $lock, private ConsentPolicy $consent, private RecipeIntelligenceInterface $recipes, private RecipeArticles $articles, private DigestIntelligenceInterface $ai, private ?LoggerInterface $logger = null)
    {
    }

    public function __invoke(PreviewRecipeMessage $message): void
    {
        $this->lock->run('recipe-'.$message->draftId, function () use ($message): void {
            $draft = $this->em->find(RecipeDraft::class, Uuid::fromString($message->draftId));

            if (!$draft instanceof RecipeDraft || RecipeDraft::PENDING !== $draft->getStatus()) {
                return;
            }

            try {
                $this->fill($draft);
            } catch (Throwable $exception) {
                $this->logger?->warning('Digest recipe preview failed', ['draftId' => $message->draftId, 'error' => $exception::class]);
                $draft->stop(RecipeDraft::FAILED);
            }
            $this->em->flush();
        });
    }

    private function fill(RecipeDraft $draft): void
    {
        if (!$this->consent->allows($draft->getOwner(), 'external_ai')) {
            $draft->stop(RecipeDraft::FAILED);

            return;
        }
        $recipe = $this->recipes->interpret($draft->getWords());

        if ($recipe->changesNothing()) {
            $draft->stop(RecipeDraft::NOT_UNDERSTOOD);

            return;
        }
        // Never saved: it only says whose sources to read, and from the last 30 days.
        $sample = new WeeklyDigest($draft->getOwner(), new DateTimeImmutable('now', new DateTimeZone('UTC'))->format('Y-m-d'), WeeklyDigest::KIND_FIRST, $draft->getOrganization());
        ['kept' => $kept, 'leftOut' => $leftOut] = $this->articles->select($sample, $recipe, true);
        $draft->ready($recipe->toArray(), [
            'items' => $this->items($kept, $sample->getScope()->getLocale(), $recipe),
            'leftOut' => array_map(static fn (SelectedArticle $article): string => $article->title, $leftOut),
        ]);
    }

    /**
     * @param list<SelectedArticle> $articles
     *
     * @return list<array{title: string, url: string, source: string, summary: ?string}>
     */
    private function items(array $articles, string $locale, DigestRecipe $recipe): array
    {
        $sample = array_slice($articles, 0, self::SUMMARIES);
        $summaries = [] === $sample ? [] : $this->ai->summarize(array_map(static fn (SelectedArticle $article): array => ['title' => $article->promptTitle, 'text' => $article->promptText], $sample), $locale, $recipe->style);

        return array_map(static fn (SelectedArticle $article, int $index): array => [
            'title' => $article->title,
            'url' => $article->url,
            'source' => $article->source,
            'summary' => $summaries[$index] ?? null,
        ], $articles, array_keys($articles));
    }
}
