<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI;

use App\Infrastructure\AI\OllamaChat;
use App\Infrastructure\AI\OllamaRecipeIntelligence;
use App\Infrastructure\External\BoundedJsonClient;

use const JSON_THROW_ON_ERROR;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OllamaRecipeIntelligenceTest extends TestCase
{
    public function testReadsTheWords(): void
    {
        $recipe = $this->ai('{"maxArticles": 4, "avoid": ["politique"], "prefer": ["IA"], "style": "short"}')->interpret('Pas de politique, quatre articles max, de l’IA, court');
        $this->assertSame([4, ['politique'], ['ia'], 'short'], [$recipe->maxArticles, $recipe->avoid, $recipe->prefer, $recipe->style]);
    }

    public function testANumberNobodyWroteIsIgnored(): void
    {
        $this->assertNull($this->ai('{"maxArticles": 5, "avoid": [], "prefer": [], "style": "short"}')->interpret('Moins d’articles')->maxArticles);
    }

    public function testAnUnusableFormIsAnError(): void
    {
        $this->expectException(RuntimeException::class);
        $this->ai('not json')->interpret('Court');
    }

    public function testFindsTheTopicsOfAnArticle(): void
    {
        $this->assertSame(['foot'], $this->ai('{"topics": [2, 9, 0, "x"]}')->matchingTopics('Match', 'Text', ['ia', 'foot']));
    }

    public function testAFailureKeepsTheArticle(): void
    {
        $this->assertSame([], $this->ai('not json')->matchingTopics('Match', 'Text', ['foot']));
    }

    private function ai(string $content): OllamaRecipeIntelligence
    {
        $http = new MockHttpClient(new MockResponse(json_encode(['message' => ['content' => $content]], JSON_THROW_ON_ERROR), ['response_headers' => ['content-type' => 'application/json']]));

        return new OllamaRecipeIntelligence(new OllamaChat(new BoundedJsonClient($http), 'http://ollama:11434', 'test'));
    }
}
