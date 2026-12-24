<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI;

use App\Infrastructure\AI\OllamaChat;
use App\Infrastructure\AI\OllamaScreenWriter;
use App\Infrastructure\External\BoundedJsonClient;

use function array_slice;

use const JSON_THROW_ON_ERROR;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OllamaScreenWriterTest extends TestCase
{
    /** @var list<string> the messages the AI got */
    private array $sent = [];

    public function testItAsksForAChangeOfTheOriginalScreenAndReadsTheCode(): void
    {
        $code = $this->writer("Voici :\n```js\nreturn el('p', {}, 'ok');\n```\nC’est fait.")->write('Range par site', null, 'fr');

        $this->assertSame("return el('p', {}, 'ok');", $code);
        $question = array_last($this->sent) ?? '';
        $this->assertStringContainsString("'Lire le mail'", $question);
        $this->assertStringEndsWith('They ask, in French: Range par site', $question);
    }

    public function testACorrectionShowsTheBrokenCodeAndItsError(): void
    {
        $this->writer('return 2;')->write('Bigger', 'return 0;', 'en', ['code' => 'return 1;', 'error' => 'a is not defined']);

        $messages = array_slice($this->sent, -3);
        $this->assertStringContainsString("return 0;\n", $messages[0]);
        $this->assertStringContainsString('return 1;', $messages[1]);
        $this->assertStringContainsString('It fails: a is not defined', $messages[2]);
    }

    #[TestWith(['Désolé, je ne peux pas.'])]
    #[TestWith([''])]
    #[TestWith(["```js\nreturn articles.map((a) =>"])]
    public function testAnAnswerWithoutCodeIsRefused(string $answer): void
    {
        $this->expectException(RuntimeException::class);
        $this->writer($answer)->write('Bigger', null, 'en');
    }

    public function testTooMuchCodeIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->writer('return '.str_repeat('1', 8000).';')->write('Bigger', null, 'en');
    }

    private function writer(string $answer): OllamaScreenWriter
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($answer): MockResponse {
            $body = $options['body'] ?? '';
            $this->assertIsString($body);
            $sent = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            $this->assertIsArray($sent);
            $this->assertIsArray($sent['messages']);
            foreach ($sent['messages'] as $message) {
                $this->assertIsArray($message);
                $this->assertIsString($message['content']);
                $this->sent[] = $message['content'];
            }

            return new JsonMockResponse(['message' => ['content' => $answer]]);
        });

        return new OllamaScreenWriter(new OllamaChat(new BoundedJsonClient($http), 'http://ollama:11434', 'local-model'));
    }
}
