<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\GitHub;

use App\Infrastructure\External\BoundedJsonClient;
use App\Infrastructure\GitHub\GitHubIssueTracker;

use function is_string;

use const JSON_THROW_ON_ERROR;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GitHubIssueTrackerTest extends TestCase
{
    /** @var list<array{string, mixed}> */
    private array $requests = [];

    public function testItNeedsATokenAndARepository(): void
    {
        $this->assertTrue($this->tracker([])->configured());
        $this->assertFalse($this->tracker([], '')->configured());
        $this->assertFalse($this->tracker([], 'secret', 'not-a-repository')->configured());
        $this->assertFalse($this->tracker([], 'secret', 'owner/name/../../user')->configured());
    }

    public function testItCreatesAnIssueWithoutWritingToAnyone(): void
    {
        $issue = $this->tracker(['number' => 7, 'html_url' => 'https://github.com/owner/name/issues/7'])->create('bug', 'Bug de @someone', 'Salut @team');
        $this->assertSame([7, 'https://github.com/owner/name/issues/7'], $issue);
        [$url, $body] = $this->requests[0];
        $this->assertSame('https://api.github.com/repos/owner/name/issues', $url);
        $this->assertIsArray($body);
        $this->assertSame("Bug de @\u{200B}someone", $body['title']);
        $this->assertStringStartsWith("Salut @\u{200B}team", is_string($body['body']) ? $body['body'] : '');
        $this->assertSame(['bug'], $body['labels']);
    }

    public function testItListsOpenIssues(): void
    {
        $node = ['number' => 7, 'title' => "Bug de @\u{200B}someone", 'url' => 'https://github.com/owner/name/issues/7', 'createdAt' => '2026-12-29T10:00:00Z', 'viewerDidAuthor' => true, 'labels' => ['nodes' => [['name' => 'bug']]]];
        ['issues' => $issues, 'isComplete' => $isComplete] = $this->tracker($this->page([$node, ['labels' => ['nodes' => []]] + $node]))->open();
        $this->assertTrue($isComplete);
        $this->assertSame([7, 'Bug de @someone', 'bug', true], [$issues[0]->number, $issues[0]->title, $issues[0]->kind, $issues[0]->isOurs]);
        $this->assertSame('idea', $issues[1]->kind);
        $this->assertFalse($this->tracker($this->page([], true))->open()['isComplete']);
    }

    public function testAnErrorIsNotAnEmptyList(): void
    {
        $this->expectException(RuntimeException::class);
        $this->tracker(['data' => ['repository' => null], 'errors' => [['message' => 'Not found']]])->open();
    }

    /**
     * @param list<array<string, mixed>> $nodes
     *
     * @return array<string, mixed>
     */
    private function page(array $nodes, bool $hasNextPage = false): array
    {
        return ['data' => ['repository' => ['issues' => ['pageInfo' => ['hasNextPage' => $hasNextPage], 'nodes' => $nodes]]]];
    }

    /** @param array<string, mixed> $answer */
    private function tracker(array $answer, string $token = 'secret', string $repository = 'owner/name'): GitHubIssueTracker
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($answer): MockResponse {
            $this->requests[] = [$url, json_decode(is_string($options['body'] ?? null) ? $options['body'] : '', true)];

            return new MockResponse(json_encode($answer, JSON_THROW_ON_ERROR));
        });

        return new GitHubIssueTracker(new BoundedJsonClient($http), $token, $repository, 'https://api.github.com');
    }
}
