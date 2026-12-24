<?php

declare(strict_types=1);

namespace App\Infrastructure\AI;

use App\Infrastructure\External\BoundedJsonClient;

use function in_array;
use function is_array;
use function is_string;

use const PHP_URL_HOST;
use const PHP_URL_QUERY;
use const PHP_URL_SCHEME;
use const PHP_URL_USER;

use RuntimeException;

/** One bounded, structured question to a local Ollama. */
final readonly class OllamaChat
{
    private const array LOCAL_HOSTS = ['localhost', '127.0.0.1', '[::1]', 'host.containers.internal', 'ollama'];

    public function __construct(private BoundedJsonClient $http, private string $baseUrl = '', private string $model = '')
    {
    }

    public function configured(): bool
    {
        return '' !== $this->model && in_array(parse_url($this->baseUrl, PHP_URL_HOST), self::LOCAL_HOSTS, true)
            && in_array(parse_url($this->baseUrl, PHP_URL_SCHEME), ['http', 'https'], true) && null === parse_url($this->baseUrl, PHP_URL_USER) && null === parse_url($this->baseUrl, PHP_URL_QUERY);
    }

    /**
     * @param list<array{role: string, content: string}> $messages
     * @param array<string, mixed> $properties JSON schema of the answer, all properties required
     */
    public function ask(array $messages, array $properties, float $temperature, int $seconds): string
    {
        $data = $this->http->request('POST', rtrim($this->baseUrl, '/').'/api/chat', ['json' => [
            'model' => $this->model,
            'stream' => false,
            'think' => false,
            'format' => ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties)],
            // Some models ignore "think": false. An already closed reasoning block makes them answer at once.
            'messages' => [...$messages, ['role' => 'assistant', 'content' => '', 'thinking' => "\n\n"]],
            'options' => ['temperature' => $temperature, 'num_predict' => 300, 'num_ctx' => 4096],
        ], 'timeout' => $seconds, 'max_duration' => $seconds]);
        $message = $data['message'] ?? null;

        if (!is_array($message) || !is_string($message['content'] ?? null)) {
            throw new RuntimeException('Invalid digest inference response.');
        }

        return $message['content'];
    }
}
