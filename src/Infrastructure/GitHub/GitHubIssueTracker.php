<?php

declare(strict_types=1);

namespace App\Infrastructure\GitHub;

use App\Domain\Support\DTO\OpenIssue;
use App\Domain\Support\Port\IssueTrackerInterface;
use App\Entity\Ticket;
use App\Infrastructure\External\BoundedJsonClient;
use DateTimeImmutable;

use function in_array;
use function is_array;
use function is_int;
use function is_string;

use RuntimeException;

final readonly class GitHubIssueTracker implements IssueTrackerInterface
{
    private const string OPEN_ISSUES = <<<'GRAPHQL'
        query($owner: String!, $name: String!) {
          repository(owner: $owner, name: $name) {
            issues(first: 100, states: OPEN, orderBy: {field: CREATED_AT, direction: DESC}) {
              pageInfo { hasNextPage }
              nodes { number title url createdAt viewerDidAuthor labels(first: 10) { nodes { name } } }
            }
          }
        }
        GRAPHQL;

    /** @param string $repository "owner/name" */
    public function __construct(private BoundedJsonClient $http, private string $token, private string $repository, private string $apiUrl)
    {
    }

    public function configured(): bool
    {
        return '' !== $this->token && 1 === preg_match('#^[\w.-]+/[\w.-]+$#D', $this->repository);
    }

    public function open(): array
    {
        [$owner, $name] = explode('/', $this->repository);
        $data = $this->request('/graphql', ['query' => self::OPEN_ISSUES, 'variables' => ['owner' => $owner, 'name' => $name]]);
        $repository = is_array($data['data'] ?? null) ? $data['data']['repository'] ?? null : null;
        $list = is_array($repository) ? $repository['issues'] ?? null : null;

        // GraphQL answers 200 with errors.
        if (isset($data['errors']) || !is_array($list) || !is_array($list['nodes'] ?? null) || !is_array($list['pageInfo'] ?? null)) {
            throw new RuntimeException('GitHub did not list the issues.');
        }

        return ['issues' => array_values(array_map($this->issue(...), $list['nodes'])), 'isComplete' => false === ($list['pageInfo']['hasNextPage'] ?? null)];
    }

    public function create(string $kind, string $title, string $body): array
    {
        $issue = $this->request('/repos/'.$this->repository.'/issues', [
            'title' => $this->withoutMentions($title),
            'body' => $this->withoutMentions($body)."\n\n---\nEnvoyé depuis Signalist.",
            'labels' => [Ticket::BUG === $kind ? 'bug' : 'enhancement'],
        ]);
        $number = $issue['number'] ?? null;
        $url = $issue['html_url'] ?? null;

        if (!is_int($number) || !is_string($url)) {
            throw new RuntimeException('GitHub did not confirm the issue.');
        }

        return [$number, $url];
    }

    private function issue(mixed $node): OpenIssue
    {
        if (!is_array($node) || !is_int($node['number'] ?? null) || !is_string($node['title'] ?? null) || !is_string($node['url'] ?? null) || !is_string($node['createdAt'] ?? null)) {
            throw new RuntimeException('GitHub sent an invalid issue.');
        }
        $labels = is_array($node['labels'] ?? null) && is_array($node['labels']['nodes'] ?? null) ? array_column($node['labels']['nodes'], 'name') : [];

        return new OpenIssue($node['number'], str_replace("\u{200B}", '', $node['title']), $node['url'], in_array('bug', $labels, true) ? Ticket::BUG : Ticket::IDEA, new DateTimeImmutable($node['createdAt']), true === ($node['viewerDidAuthor'] ?? null));
    }

    /** GitHub writes to every "@name" it finds. */
    private function withoutMentions(string $text): string
    {
        return str_replace('@', "@\u{200B}", $text);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function request(string $path, array $body): array
    {
        return $this->http->request('POST', rtrim($this->apiUrl, '/').$path, ['json' => $body, 'headers' => [
            'Authorization' => 'Bearer '.$this->token,
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
            'User-Agent' => 'Signalist',
        ]]);
    }
}
