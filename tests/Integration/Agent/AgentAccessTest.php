<?php

declare(strict_types=1);

namespace App\Tests\Integration\Agent;

use App\Domain\Agent\Handler\AgentKeyHandler;
use App\Entity\Article;
use App\Entity\Category;
use App\Entity\Feed;
use App\Entity\Organization;
use App\Entity\OrganizationMember;
use App\Entity\User;
use App\Entity\WeeklyDigest;
use App\Infrastructure\MCP\ArticleTools;
use App\Infrastructure\MCP\DigestTools;
use App\Infrastructure\MCP\McpServerFactory;
use App\Tests\Integration\DatabaseTestCase;
use DateTimeImmutable;

use function is_array;
use function is_string;

use const JSON_THROW_ON_ERROR;

use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use stdClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpKernel\KernelInterface;

final class AgentAccessTest extends DatabaseTestCase
{
    private KernelBrowser $client;

    private User $ana;

    private string $session = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = $this->user('ana@example.test');
        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $this->client = new KernelBrowser(self::$kernel);
        $this->client->disableReboot();
        self::getContainer()->set(McpServerFactory::class, new McpServerFactory(self::getContainer()->get(ArticleTools::class), sys_get_temp_dir().'/signalist-agent-tests', self::getContainer()->get(DigestTools::class), true));
    }

    public function testAnAgentReadsWhatItsUserReadsAndNothingElse(): void
    {
        $bob = $this->user('bob@example.test');
        $team = new Organization('Les Devs');
        $secret = new Organization('Secret');
        $this->save($team, $secret, new OrganizationMember($team, $this->ana, 'reader'), new OrganizationMember($team, $bob, 'admin'), new OrganizationMember($secret, $bob, 'admin'));
        $this->article('perso', $this->ana);
        $this->article('equipe', $bob, $team);
        $this->article('bob', $bob);
        $this->article('secret', $bob, $secret);
        $mine = new WeeklyDigest($this->ana, '2026-12-21', organization: $team);
        $mine->complete([['title' => 'Un titre', 'url' => 'https://example.com/a', 'source' => 'Blog', 'summary' => 'Un résumé.']]);
        $foreign = new WeeklyDigest($bob, '2026-12-21');
        $foreign->complete([['title' => 'Privé', 'url' => 'https://example.com/b', 'source' => 'Blog', 'summary' => 'Privé.']]);
        $this->save($mine, $foreign);
        $this->connect($this->key());

        $articles = $this->tool('search_articles', ['query' => 'ARTICLE'])['articles'];
        $this->assertIsArray($articles);
        $this->assertEqualsCanonicalizing(['Article perso', 'Article equipe'], array_column($articles, 'title'));
        $this->assertSame([], $this->tool('search_articles', ['query' => '%'])['articles'], 'Wildcards are plain characters.');
        $digests = $this->tool('list_digests')['digests'];
        $this->assertIsArray($digests);
        $this->assertSame([$mine->getId()->toRfc4122()], array_column($digests, 'id'));
        $sources = $this->tool('list_sources');
        $this->assertIsArray($sources['teams']);
        $this->assertSame(['Les Devs'], array_column($sources['teams'], 'team'));
    }

    public function testAnAgentGetsNoFeedPasswordAndNoPersonalData(): void
    {
        $this->article('perso', $this->ana);
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement('UPDATE feed SET url = :url, last_error = :error', ['url' => 'https://reader:hunter2@example.com/rss?token=s3cret', 'error' => 'HTTP 500 on https://reader:hunter2@example.com/rss']);
        $connection->executeStatement('UPDATE article SET title = :title, author = :author, content = :content', ['title' => 'Article de Zoé Martin', 'author' => 'Zoé Martin', 'content' => 'Écris à zoe@example.test ou au +33 6 12 34 56 78, signé Zoé Martin.']);
        $digest = new WeeklyDigest($this->ana, '2026-12-21');
        $digest->complete([['title' => 'Écrire à zoe@example.test', 'url' => 'https://example.com/a', 'source' => 'Blog', 'summary' => 'Un résumé.']]);
        $this->save($digest);
        $key = $this->key();
        $this->entityManager->clear();
        $this->connect($key);

        $this->assertStringNotContainsString('zoe@', json_encode($this->tool('list_digests'), JSON_THROW_ON_ERROR));
        $sources = json_encode($this->tool('list_sources'), JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('"website":"example.com"', $sources);
        $this->assertStringNotContainsString('hunter2', $sources);
        $this->assertStringNotContainsString('s3cret', $sources);
        $articles = $this->tool('search_articles', ['query' => 'article'])['articles'];
        $this->assertIsArray($articles);
        $this->assertSame(['Article de [PERSON]'], array_column($articles, 'title'));
        $this->assertSame(['Écris à [EMAIL] ou au [PHONE], signé [PERSON].'], array_column($articles, 'excerpt'));
    }

    public function testKeysOnlyOpenTheAgentEntrance(): void
    {
        $key = $this->key();
        $this->assertStringStartsWith(AgentKeyHandler::PREFIX, $key);
        $this->request('GET', '/api/v1/user/profile', $key);
        $this->assertSame(401, $this->httpStatus());
        $this->request('POST', '/mcp/', self::getContainer()->get(JWTTokenManagerInterface::class)->create($this->ana), $this->initialize());
        $this->assertSame(401, $this->httpStatus());
        $this->request('POST', '/mcp/', $key, $this->initialize());
        $this->assertSame(200, $this->httpStatus());
        $stored = $this->entityManager->getConnection()->fetchAssociative('SELECT token_hash, last_used_at FROM agent_key');
        $this->assertIsArray($stored);
        $this->assertSame(hash('sha256', $key), $stored['token_hash']);
        $this->assertNotNull($stored['last_used_at']);
    }

    public function testExpiredRevokedAndUnavailableAccountsAreRefused(): void
    {
        $key = $this->key();
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement('UPDATE agent_key SET expires_at = :past', ['past' => '2020-01-01 00:00:00']);
        $this->entityManager->clear();
        $this->request('POST', '/mcp/', $key, $this->initialize());
        $this->assertSame(401, $this->httpStatus());

        $connection->executeStatement('UPDATE agent_key SET expires_at = :future', ['future' => '2099-01-01 00:00:00']);
        $connection->executeStatement('UPDATE "user" SET email_verified_at = NULL');
        $this->entityManager->clear();
        $this->request('POST', '/mcp/', $key, $this->initialize());
        $this->assertSame(401, $this->httpStatus());

        $connection->executeStatement('UPDATE "user" SET email_verified_at = :now, processing_restricted = true', ['now' => '2026-01-01 00:00:00']);
        $this->entityManager->clear();
        $this->request('POST', '/mcp/', $key, $this->initialize());
        $this->assertSame(401, $this->httpStatus(), 'A paused account sends nothing to an agent.');

        $connection->executeStatement('UPDATE "user" SET processing_restricted = false');
        $this->entityManager->clear();
        $ana = $this->entityManager->find(User::class, $this->ana->getId());
        $this->assertInstanceOf(User::class, $ana);
        self::getContainer()->get(AgentKeyHandler::class)->revokeAll($ana);
        $this->request('POST', '/mcp/', $key, $this->initialize());
        $this->assertSame(401, $this->httpStatus());
    }

    public function testKeysAreManagedByTheirOwnerAndShownOnce(): void
    {
        $jwt = self::getContainer()->get(JWTTokenManagerInterface::class)->create($this->ana);
        $created = $this->api('POST', '', $jwt, ['name' => 'Claude'], 201);
        $this->assertIsString($created['token']);
        $list = $this->api('GET', '', $jwt, null, 200);
        $this->assertIsArray($list['items']);
        $this->assertArrayNotHasKey('token', is_array($list['items'][0]) ? $list['items'][0] : []);
        $this->assertStringEndsWith('/mcp/', is_string($list['url']) ? $list['url'] : '');
        for ($i = 0; $i < 4; ++$i) {
            $this->api('POST', '', $jwt, ['name' => 'Agent '.$i], 201);
        }
        $other = self::getContainer()->get(JWTTokenManagerInterface::class)->create($this->user('eve@example.test'));
        $path = '/'.(is_string($created['id']) ? $created['id'] : '');
        $this->api('DELETE', $path, $other, null, 404);
        $this->api('DELETE', $path, $jwt, null, 204);
        $this->api('POST', '', $jwt, ['name' => 'Fifth'], 201);
        $this->api('POST', '', $jwt, ['name' => 'One too many'], 402);
    }

    private function key(): string
    {
        return self::getContainer()->get(AgentKeyHandler::class)->create($this->ana, 'Claude')[1];
    }

    private function connect(string $key): void
    {
        $this->client->setServerParameter('HTTP_AUTHORIZATION', 'Bearer '.$key);
        $this->request('POST', '/mcp/', $key, $this->initialize());
        $this->assertSame(200, $this->httpStatus(), (string) $this->client->getResponse()->getContent());
        $this->session = $this->client->getResponse()->headers->get('Mcp-Session-Id') ?? '';
    }

    /** @param array<string, string> $arguments
     * @return array<string|int, mixed>
     */
    private function tool(string $name, array $arguments = []): array
    {
        $authorization = $this->client->getServerParameter('HTTP_AUTHORIZATION');
        $this->request('POST', '/mcp/', substr(is_string($authorization) ? $authorization : '', 7), ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => [] === $arguments ? new stdClass() : $arguments]]);
        $body = $this->client->getInternalResponse()->getContent();
        $this->assertSame(200, $this->httpStatus(), $body);
        $this->assertSame(1, preg_match('/\{"jsonrpc".*\}/s', $body, $match), $body);
        $result = json_decode($match[0] ?? '', true, flags: JSON_THROW_ON_ERROR);
        $content = is_array($result) && is_array($result['result'] ?? null) && is_array($result['result']['content'] ?? null) ? $result['result']['content'][0] ?? null : null;
        $data = json_decode(is_array($content) && is_string($content['text'] ?? null) ? $content['text'] : 'null', true);
        $this->assertIsArray($data, $body);

        return $data;
    }

    /** @return array<string, mixed> */
    private function initialize(): array
    {
        return ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25', 'capabilities' => new stdClass(), 'clientInfo' => ['name' => 'test', 'version' => '1.0']]];
    }

    /** @param array<string, mixed>|null $body
     * @return array<string|int, mixed>
     */
    private function api(string $method, string $path, string $token, ?array $body, int $status): array
    {
        $this->request($method, '/api/v1/user/agent-keys'.$path, $token, $body);
        $this->assertSame($status, $this->httpStatus(), (string) $this->client->getResponse()->getContent());
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return is_array($data) ? $data : [];
    }

    /** @param array<string, mixed>|null $body */
    private function request(string $method, string $path, string $token, ?array $body = null): void
    {
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream'];
        $this->client->request($method, $path, server: '' === $this->session ? $headers : [...$headers, 'HTTP_MCP_SESSION_ID' => $this->session, 'HTTP_MCP_PROTOCOL_VERSION' => '2025-11-25'], content: null === $body ? null : json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function httpStatus(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    private function user(string $email): User
    {
        $user = new User()->setEmail($email)->setPassword('hash')->setEmailVerifiedAt(new DateTimeImmutable());
        $this->save($user);

        return $user;
    }

    private function article(string $name, User $owner, ?Organization $team = null): void
    {
        $category = new Category()->setOwner($owner)->setName($name)->setSlug($name);

        if ($team instanceof Organization) {
            $category->setOrganization($team);
        }
        $feed = new Feed()->setOwner($owner)->setCategory($category)->setUrl('https://example.com/'.$name)->setTitle($name);
        $this->save($category, $feed, new Article()->setGuid($name)->setTitle('Article '.$name)->setUrl('https://example.com/a/'.$name)->setContent('Texte')->setFeed($feed));
    }

    private function save(object ...$entities): void
    {
        foreach ($entities as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
    }
}
