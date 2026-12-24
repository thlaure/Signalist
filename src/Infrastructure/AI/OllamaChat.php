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

/** One bounded question to one model of a local Ollama. */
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
     * @param list<array<string, string>> $messages
     * @param array{temperature: float, num_predict: int, num_ctx: int} $options
     * @param array<string, mixed>|null $format JSON schema of the answer, null for plain text
     */
    public function ask(array $messages, array $options, int $seconds, ?array $format = null): string
    {
        if (!$this->configured()) {
            throw new RuntimeException('Local inference is not configured.');
        }
        $data = $this->http->request('POST', rtrim($this->baseUrl, '/').'/api/chat', ['json' => [
            'model' => $this->model,
            'stream' => false,
            'think' => false,
            ...null === $format ? [] : ['format' => $format],
            'messages' => $messages,
            'options' => $options,
        ], 'timeout' => $seconds, 'max_duration' => $seconds]);
        $message = $data['message'] ?? null;

        if (!is_array($message) || !is_string($message['content'] ?? null)) {
            throw new RuntimeException('Invalid inference response.');
        }

        return $message['content'];
    }
}
