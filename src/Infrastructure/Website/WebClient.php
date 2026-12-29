<?php

declare(strict_types=1);

namespace App\Infrastructure\Website;

use function is_string;

use RuntimeException;

use function strlen;

use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Every address read on the web goes through here: never the private network, and never without limits. */
final readonly class WebClient
{
    /** The name that a robots.txt can use. */
    public const string NAME = 'Signalist';

    private HttpClientInterface $http;

    public function __construct(HttpClientInterface $http)
    {
        $this->http = new NoPrivateNetworkHttpClient($http);
    }

    /** @throws RuntimeException with the status as its code when the answer is not 200 */
    public function get(string $url, int $maxBytes): WebResponse
    {
        $response = $this->http->request('GET', $url, [
            'timeout' => 10,
            'max_duration' => 20,
            'max_redirects' => 3,
            'buffer' => false,
            'headers' => ['User-Agent' => self::NAME.'/1.0'],
            'extra' => ['trace_content' => false],
        ]);
        $status = $response->getStatusCode();

        if (200 !== $status) {
            $response->cancel();

            throw new RuntimeException('The site returned an unsuccessful response.', $status);
        }
        $content = '';
        foreach ($this->http->stream($response) as $chunk) {
            $content .= $chunk->getContent();

            if (strlen($content) > $maxBytes) {
                $response->cancel();

                throw new RuntimeException('The response exceeded the size limit.');
            }
        }
        $finalUrl = $response->getInfo('url');

        return new WebResponse($content, is_string($finalUrl) ? $finalUrl : $url, array_map(array_values(...), $response->getHeaders()));
    }
}
