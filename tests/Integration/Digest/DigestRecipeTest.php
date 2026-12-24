<?php

declare(strict_types=1);

namespace App\Tests\Integration\Digest;

use App\Domain\Digest\DTO\DigestRecipe;
use App\Domain\Digest\Handler\RecipeHandler;
use App\Domain\Digest\Message\PreviewRecipeMessage;
use App\Domain\Digest\MessageHandler\PreviewRecipeMessageHandler;
use App\Domain\Digest\Port\DigestIntelligenceInterface;
use App\Domain\Digest\Port\RecipeIntelligenceInterface;
use App\Domain\Digest\Service\ArticleSelector;
use App\Domain\Digest\Service\DigestLimits;
use App\Domain\Digest\Service\RecipeArticles;
use App\Domain\Privacy\Exception\ConsentRequiredException;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Entity\Article;
use App\Entity\Category;
use App\Entity\Feed;
use App\Entity\Organization;
use App\Entity\OrganizationMember;
use App\Entity\RecipeDraft;
use App\Entity\User;
use App\Entity\UserConsent;
use App\Entity\WeeklyDigest;
use App\Infrastructure\Async\JobLock;
use App\Tests\Integration\DatabaseTestCase;

use function count;

use DateTimeImmutable;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class DigestRecipeTest extends DatabaseTestCase
{
    private User $reader;

    private RecipeHandler $recipes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reader = new User()->setEmail('reader@example.test')->setPassword('hash')->setEmailVerifiedAt(new DateTimeImmutable());
        $category = new Category()->setOwner($this->reader)->setName('Sources')->setSlug('sources');
        $feed = new Feed()->setOwner($this->reader)->setCategory($category)->setTitle('Blog')->setUrl('https://example.com/feed');
        $this->save($this->reader, new UserConsent($this->reader, 'external_ai', true), $category, $feed);
        foreach (['Tram', 'Foot', 'Climat', 'Pain'] as $age => $title) {
            $this->save(new Article()->setGuid($title)->setTitle($title)->setUrl('https://example.com/'.$title)->setContent('Un contenu assez long.')->setFeed($feed)->setPublishedAt(new DateTimeImmutable('-'.($age + 1).' hours')));
        }
        $this->recipes = self::getContainer()->get(RecipeHandler::class);
    }

    public function testAPreviewChangesNothingUntilItIsKept(): void
    {
        // An article already quoted still helps to judge a preview.
        $sent = new WeeklyDigest($this->reader, '2026-01-05');
        $sent->complete([['title' => 'Tram', 'url' => 'https://example.com/Tram', 'source' => 'Blog', 'summary' => 'x']]);
        $this->save($sent);

        $this->preview(DigestRecipe::create('Pas de foot, le climat d’abord, 2 articles', 2, ['foot'], ['climat'], 'short'));

        $shown = $this->recipes->show($this->reader);
        $this->assertNull($shown['recipe']);
        $this->assertIsArray($shown['draft']);
        $this->assertSame('ready', $shown['draft']['status']);
        $this->assertIsArray($shown['draft']['preview']);
        $this->assertIsArray($shown['draft']['preview']['items']);
        $this->assertSame(['Climat', 'Tram'], array_column($shown['draft']['preview']['items'], 'title'));
        $this->assertSame(['Résumé 0', 'Résumé 1'], array_column($shown['draft']['preview']['items'], 'summary'));
        $this->assertSame(['Foot'], $shown['draft']['preview']['leftOut']);

        $this->recipes->keep($this->reader);
        $kept = $this->recipes->show($this->reader);
        $this->assertNull($kept['draft']);
        $this->assertIsArray($kept['recipe']);
        $this->assertSame(['foot'], $kept['recipe']['avoid']);

        $this->recipes->reset($this->reader);
        $this->assertNull($this->recipes->show($this->reader)['recipe']);
    }

    public function testWordsWithoutAnySettingAreSaidSo(): void
    {
        $this->preview(DigestRecipe::create('En rose', null, [], [], 'normal'));
        $this->assertSame(RecipeDraft::NOT_UNDERSTOOD, $this->draft()->getStatus());
        $this->expectException(ConflictHttpException::class);
        $this->recipes->keep($this->reader);
    }

    public function testABrokenAiEndsTheDraft(): void
    {
        $this->preview(null);
        $this->assertSame(RecipeDraft::FAILED, $this->draft()->getStatus());
    }

    public function testANewTryReplacesTheOldOneAndDiscardForgetsIt(): void
    {
        $this->recipes->try($this->reader, 'un');
        $this->recipes->try($this->reader, ' deux ');
        $this->assertSame(1, $this->entityManager->getRepository(RecipeDraft::class)->count([]));
        $this->assertSame('deux', $this->draft()->getWords());
        $this->recipes->discard($this->reader);
        $this->assertNull($this->recipes->show($this->reader)['draft']);
    }

    public function testTheAiNeedsConsent(): void
    {
        $other = new User()->setEmail('other@example.test')->setPassword('hash')->setEmailVerifiedAt(new DateTimeImmutable());
        $this->save($other);
        $this->expectException(ConsentRequiredException::class);
        $this->recipes->try($other, 'Court');
    }

    public function testATeamDraftStaysApartFromThePersonalOneAndFromOtherMembers(): void
    {
        $team = new Organization('Les Devs');
        $colleague = new User()->setEmail('colleague@example.test')->setPassword('hash')->setEmailVerifiedAt(new DateTimeImmutable());
        $this->save($team, $colleague, new OrganizationMember($team, $this->reader, 'admin'), new OrganizationMember($team, $colleague, 'curator'));
        $this->recipes->try($this->reader, 'Pour nous', $team);

        $this->assertNull($this->recipes->show($this->reader)['draft']);
        $this->assertNull($this->recipes->show($colleague, $team)['draft']);
        $draft = $this->recipes->show($this->reader, $team)['draft'];
        $this->assertIsArray($draft);
        $this->assertSame('Pour nous', $draft['words']);
    }

    private function preview(?DigestRecipe $recipe): void
    {
        $reading = $this->createStub(RecipeIntelligenceInterface::class);
        $recipe instanceof DigestRecipe ? $reading->method('interpret')->willReturn($recipe) : $reading->method('interpret')->willThrowException(new RuntimeException('down'));
        $reading->method('matchingTopics')->willReturnCallback(static fn (string $title): array => [mb_strtolower($title)]);
        $writing = $this->createStub(DigestIntelligenceInterface::class);
        $writing->method('summarize')->willReturnCallback(static fn (array $articles): array => array_map(static fn (int $index): string => 'Résumé '.$index, range(0, count($articles) - 1)));
        $container = self::getContainer();
        $handler = new PreviewRecipeMessageHandler($this->entityManager, $container->get(JobLock::class), $container->get(ConsentPolicy::class), $reading, new RecipeArticles($container->get(ArticleSelector::class), $reading, new DigestLimits()), $writing);

        $this->recipes->try($this->reader, 'Mes mots');
        $handler(new PreviewRecipeMessage($this->draft()->getId()->toRfc4122()));
        $this->entityManager->clear();
        $this->reader = $this->entityManager->getRepository(User::class)->findOneBy(['email' => 'reader@example.test']) ?? throw new RuntimeException('No reader.');
    }

    private function draft(): RecipeDraft
    {
        return $this->entityManager->getRepository(RecipeDraft::class)->findOneBy([]) ?? throw new RuntimeException('No draft.');
    }

    private function save(object ...$entities): void
    {
        foreach ($entities as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
    }
}
