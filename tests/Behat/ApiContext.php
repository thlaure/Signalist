<?php

declare(strict_types=1);

namespace App\Tests\Behat;

use App\DataFixtures\UserFixture;
use App\Entity\Article;
use App\Entity\Feed;
use App\Entity\User;

use function array_key_exists;

use Behat\Behat\Context\Context;
use Behat\Behat\Hook\Scope\BeforeScenarioScope;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Mink\Driver\BrowserKitDriver;
use Behat\Mink\Session;

use function count;

use DateTimeImmutable;
use Doctrine\Common\DataFixtures\Executor\ORMExecutor;
use Doctrine\Common\DataFixtures\Loader;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

use function gettype;
use function is_array;
use function is_numeric;
use function is_scalar;
use function is_string;
use function json_decode;
use function json_encode;

use const JSON_ERROR_NONE;

use function json_last_error;

use const JSON_THROW_ON_ERROR;

use function preg_match;
use function preg_replace_callback;

use RuntimeException;

use function sprintf;
use function str_contains;

use Symfony\Component\BrowserKit\AbstractBrowser;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class ApiContext implements Context
{
    /** @var array<string, mixed>|null */
    private ?array $lastResponseData = null;

    /** @var array<string, string> */
    private array $storedVariables = [];

    private ?string $jwtToken = null;

    private static bool $hasSchema = false;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Session $session,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    /**
     * @BeforeScenario
     */
    public function resetDatabase(BeforeScenarioScope $scope): void
    {
        $database = $this->entityManager->getConnection()->getParams()['dbname'] ?? '';

        if (!is_string($database) || !str_ends_with($database, '_test')) {
            throw new RuntimeException('API tests require a disposable _test database.');
        }

        // Creating the tables takes most of the time of a scenario: do it once, then only empty them.
        if (self::$hasSchema) {
            $this->emptyTables();
        } else {
            $schemaTool = new SchemaTool($this->entityManager);
            $schemaTool->dropDatabase();
            $schemaTool->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
            self::$hasSchema = true;
        }

        $this->entityManager->clear();
        $this->storedVariables = [];
        $this->lastResponseData = null;
        $this->jwtToken = null;
    }

    /**
     * @Given there are default users
     */
    public function thereAreDefaultUsers(): void
    {
        $loader = new Loader();
        $loader->addFixture(new UserFixture($this->passwordHasher));

        $executor = new ORMExecutor($this->entityManager);
        $executor->execute($loader->getFixtures(), append: true);

        $this->entityManager->clear();
    }

    /**
     * @Given there is an unverified user :email with password :password
     */
    public function thereIsAnUnverifiedUser(string $email, string $password): void
    {
        $user = new User();
        $user->setEmail($email);
        $user->setPassword($this->passwordHasher->hashPassword($user, $password));

        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->entityManager->clear();
    }

    /**
     * @Given I am authenticated as :email
     */
    public function iAmAuthenticatedAs(string $email): void
    {
        $this->getClient()->request(
            'POST',
            '/api/v1/auth/login',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            json_encode(['email' => $email, 'password' => 'password'], JSON_THROW_ON_ERROR),
        );

        $content = $this->session->getPage()->getContent();
        /** @var array{token: string}|null $data */
        $data = json_decode($content, true);

        if (JSON_ERROR_NONE !== json_last_error() || !isset($data['token'])) {
            throw new RuntimeException('Authentication failed: '.$content);
        }

        $this->jwtToken = $data['token'];
        $this->lastResponseData = null;
    }

    private function emptyTables(): void
    {
        $connection = $this->entityManager->getConnection();
        $tables = $connection->fetchFirstColumn("SELECT quote_ident(tablename) FROM pg_tables WHERE schemaname = 'public'");
        $connection->executeStatement('TRUNCATE '.implode(', ', $tables).' RESTART IDENTITY CASCADE');
    }

    /**
     * @Given I am not authenticated
     */
    public function iAmNotAuthenticated(): void
    {
        $this->jwtToken = null;
    }

    /**
     * @Given I set the content type to JSON
     */
    public function iSetTheContentTypeToJson(): void
    {
        // Headers are set per-request
    }

    /**
     * @When I send a :method request to :url
     */
    public function iSendARequestTo(string $method, string $url): void
    {
        $url = $this->replaceStoredVariables($url);
        $this->getClient()->request(
            $method,
            $url,
            [],
            [],
            $this->buildHeaders('application/json'),
        );
        $this->lastResponseData = null;
    }

    /**
     * @When I send a :method request to :url with body:
     */
    public function iSendARequestToWithBody(string $method, string $url, PyStringNode $body): void
    {
        $url = $this->replaceStoredVariables($url);
        $bodyContent = $this->replaceStoredVariables($body->getRaw());

        $contentType = 'PATCH' === $method ? 'application/merge-patch+json' : 'application/json';

        $this->getClient()->request(
            $method,
            $url,
            [],
            [],
            $this->buildHeaders($contentType),
            $bodyContent,
        );
        $this->lastResponseData = null;
    }

    /**
     * @Then the response status code should be :code
     */
    public function theResponseStatusCodeShouldBe(int $code): void
    {
        $actual = $this->session->getStatusCode();

        if ($actual !== $code) {
            throw new RuntimeException(sprintf(
                'Expected status code %d, got %d. Response: %s',
                $code,
                $actual,
                $this->session->getPage()->getContent(),
            ));
        }
    }

    /**
     * @Then the response should be JSON
     */
    public function theResponseShouldBeJson(): void
    {
        $content = $this->session->getPage()->getContent();
        /** @var array<string, mixed>|null $data */
        $data = json_decode($content, true);

        if (JSON_ERROR_NONE !== json_last_error()) {
            throw new RuntimeException('Response is not valid JSON: '.$content);
        }

        $this->lastResponseData = $data;
    }

    /**
     * @Then the JSON response should contain :key
     */
    public function theJsonResponseShouldContain(string $key): void
    {
        $data = $this->getJsonResponse();

        if (!array_key_exists($key, $data)) {
            throw new RuntimeException(sprintf(
                'JSON response does not contain key "%s". Keys: %s',
                $key,
                implode(', ', array_keys($data)),
            ));
        }
    }

    /**
     * @Then the JSON response :key should equal :value
     */
    public function theJsonResponseKeyShouldEqual(string $key, string $value): void
    {
        $actual = $this->getJsonResponse();

        // "setup.canRequest" reads a key inside another one.
        foreach (explode('.', $key) as $part) {
            if (!is_array($actual) || !array_key_exists($part, $actual)) {
                throw new RuntimeException(sprintf('Key "%s" not found in response', $key));
            }

            $actual = $actual[$part];
        }

        $expected = $this->castValue($value);

        if ($actual !== $expected) {
            $actualString = is_array($actual) ? (string) json_encode($actual) : (is_scalar($actual) ? (string) $actual : '');

            throw new RuntimeException(sprintf(
                'Expected "%s" to equal "%s", got "%s"',
                $key,
                $value,
                $actualString,
            ));
        }
    }

    /**
     * @Then the JSON collection should be empty
     */
    public function theJsonCollectionShouldBeEmpty(): void
    {
        $data = $this->getJsonResponse();

        // Handle paginated envelope format {items, total, page, limit, pages}
        if (isset($data['items'])) {
            $items = $data['items'];
            // items may itself be a Hydra collection
            /** @var array<mixed> $collection */
            $collection = is_array($items) && isset($items['member']) && is_array($items['member'])
                ? $items['member']
                : (is_array($items) && !isset($items['@type']) ? $items : []);

            if ([] !== $collection) {
                throw new RuntimeException('Expected empty collection, got: '.json_encode($collection));
            }

            return;
        }

        // Handle Hydra collection format
        if (isset($data['member'])) {
            if ([] !== $data['member']) {
                throw new RuntimeException('Expected empty collection, got: '.json_encode($data['member']));
            }

            return;
        }

        // Handle plain array
        if ([] !== $data) {
            throw new RuntimeException('Expected empty array, got: '.json_encode($data));
        }
    }

    /**
     * @Then the JSON collection should have :count items
     */
    public function theJsonCollectionShouldHaveItems(int $count): void
    {
        $data = $this->getJsonResponse();

        // Handle paginated envelope format {items, total, page, limit, pages}
        if (isset($data['items'])) {
            $items = $data['items'];
            $actual = is_array($items) && isset($items['member']) && is_array($items['member'])
                ? count($items['member'])
                : (is_array($items) && !isset($items['@type']) ? count($items) : 0);
        } else {
            // Handle Hydra collection format
            $actual = isset($data['member']) && is_array($data['member']) ? count($data['member']) : count($data);
        }

        if ($actual !== $count) {
            throw new RuntimeException(sprintf('Expected %d items, got %d', $count, $actual));
        }
    }

    /**
     * @Then the JSON response should contain a valid UUID in :field
     */
    public function theJsonResponseShouldContainAValidUuidIn(string $field): void
    {
        $data = $this->getJsonResponse();

        if (!isset($data[$field])) {
            throw new RuntimeException(sprintf('Response does not contain "%s" field', $field));
        }

        $fieldValue = $data[$field];
        $pattern = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

        if (!is_string($fieldValue) || !preg_match($pattern, $fieldValue)) {
            throw new RuntimeException(sprintf('"%s" is not a valid UUID', is_scalar($fieldValue) ? (string) $fieldValue : gettype($fieldValue)));
        }
    }

    /**
     * @Then the response content type should contain :contentType
     */
    public function theResponseContentTypeShouldContain(string $contentType): void
    {
        $actual = $this->session->getResponseHeader('Content-Type');

        if (!str_contains($actual ?? '', $contentType)) {
            throw new RuntimeException(sprintf(
                'Expected content type to contain "%s", got "%s"',
                $contentType,
                $actual ?? '',
            ));
        }
    }

    /**
     * @Then the JSON response should be a RFC 7807 problem
     */
    public function theJsonResponseShouldBeRfc7807Problem(): void
    {
        $this->theResponseContentTypeShouldContain('application/problem+json');
        $this->theJsonResponseShouldContain('type');
        $this->theJsonResponseShouldContain('title');
        $this->theJsonResponseShouldContain('status');
        $this->theJsonResponseShouldContain('detail');
    }

    /**
     * @Given a category exists with name :name and slug :slug
     */
    public function aCategoryExistsWithNameAndSlug(string $name, string $slug): void
    {
        $this->getClient()->request(
            'POST',
            '/api/v1/categories',
            [],
            [],
            $this->buildHeaders('application/json'),
            json_encode(['name' => $name, 'slug' => $slug], JSON_THROW_ON_ERROR),
        );

        $statusCode = $this->session->getStatusCode();

        if (201 !== $statusCode) {
            throw new RuntimeException(sprintf(
                'Failed to create category. Status: %d, Response: %s',
                $statusCode,
                $this->session->getPage()->getContent(),
            ));
        }

        $this->lastResponseData = null;
    }

    /**
     * @Given a feed exists with title :title and URL :url in category :slug
     */
    public function aFeedExistsWithTitleAndUrlInCategory(string $title, string $url, string $slug): void
    {
        // First, get the category ID by listing categories and finding by slug
        $this->getClient()->request(
            'GET',
            '/api/v1/categories',
            [],
            [],
            $this->buildHeaders('application/json'),
        );

        $content = $this->session->getPage()->getContent();
        /** @var array{member?: list<array{id: string, slug: string}>} $data */
        $data = json_decode($content, true);
        $categoryId = null;

        if (isset($data['member'])) {
            foreach ($data['member'] as $category) {
                if ($category['slug'] === $slug) {
                    $categoryId = $category['id'];

                    break;
                }
            }
        }

        if (null === $categoryId) {
            throw new RuntimeException(sprintf('Category with slug "%s" not found', $slug));
        }

        $this->getClient()->request(
            'POST',
            '/api/v1/feeds',
            [],
            [],
            $this->buildHeaders('application/json'),
            json_encode(['url' => $url, 'categoryId' => $categoryId, 'title' => $title], JSON_THROW_ON_ERROR),
        );

        $statusCode = $this->session->getStatusCode();

        if (201 !== $statusCode) {
            throw new RuntimeException(sprintf(
                'Failed to create feed. Status: %d, Response: %s',
                $statusCode,
                $this->session->getPage()->getContent(),
            ));
        }

        $this->lastResponseData = null;
    }

    /**
     * @Given an article exists with title :title in feed :feedTitle
     */
    public function anArticleExistsWithTitleInFeed(string $title, string $feedTitle): void
    {
        $feed = $this->entityManager->getRepository(Feed::class)->findOneBy(['title' => $feedTitle]);

        if (!$feed instanceof Feed) {
            throw new RuntimeException(sprintf('Feed with title "%s" not found', $feedTitle));
        }

        $article = new Article();
        $article->setGuid('guid-'.$title);
        $article->setTitle($title);
        $article->setUrl('https://example.com/articles/'.urlencode($title));
        $article->setFeed($feed);
        $article->setPublishedAt(new DateTimeImmutable());

        $this->entityManager->persist($article);
        $this->entityManager->flush();

        $this->storedVariables['lastArticleId'] = $article->getId()->toRfc4122();
        $this->lastResponseData = null;
    }

    /**
     * @Given every source has been read
     */
    public function everySourceHasBeenRead(): void
    {
        $this->entityManager->createQuery('UPDATE '.Feed::class.' f SET f.lastFetchedAt = :now')
            ->setParameter('now', new DateTimeImmutable())
            ->execute();
        $this->entityManager->clear();
    }

    /**
     * @Given I store the last article ID as :variable
     */
    public function iStoreTheLastArticleIdAs(string $variable): void
    {
        if (!isset($this->storedVariables['lastArticleId'])) {
            throw new RuntimeException('No article has been created yet');
        }

        $this->storedVariables[$variable] = $this->storedVariables['lastArticleId'];
    }

    /**
     * @Given I store the response :field as :variable
     */
    public function iStoreTheResponseFieldAs(string $field, string $variable): void
    {
        $data = $this->getJsonResponse();

        if (!isset($data[$field])) {
            throw new RuntimeException(sprintf('Field "%s" not found in response. Available: %s', $field, implode(', ', array_keys($data))));
        }

        $fieldValue = $data[$field];

        if (!is_string($fieldValue)) {
            throw new RuntimeException(sprintf('Field "%s" is not a string', $field));
        }

        $this->storedVariables[$variable] = $fieldValue;
    }

    /**
     * @return array<string, mixed>
     */
    private function getJsonResponse(): array
    {
        if (null !== $this->lastResponseData) {
            return $this->lastResponseData;
        }

        $content = $this->session->getPage()->getContent();
        /** @var array<string, mixed>|null $data */
        $data = json_decode($content, true);

        if (JSON_ERROR_NONE !== json_last_error() || null === $data) {
            throw new RuntimeException('Response is not valid JSON: '.$content);
        }

        $this->lastResponseData = $data;

        return $data;
    }

    private function replaceStoredVariables(string $text): string
    {
        $storedVars = $this->storedVariables;
        $result = preg_replace_callback('/stored:(\w+)/', static function (array $matches) use ($storedVars): string {
            $variable = $matches[1];

            if (!isset($storedVars[$variable])) {
                throw new RuntimeException(sprintf('Variable "%s" not stored', $variable));
            }

            return $storedVars[$variable];
        }, $text);

        return $result ?? $text;
    }

    private function castValue(string $value): mixed
    {
        if ('true' === $value) {
            return true;
        }

        if ('false' === $value) {
            return false;
        }

        if ('null' === $value) {
            return null;
        }

        if (is_numeric($value)) {
            return str_contains($value, '.') ? (float) $value : (int) $value;
        }

        return $value;
    }

    /**
     * @return array<string, string>
     */
    private function buildHeaders(string $contentType): array
    {
        $headers = [
            'CONTENT_TYPE' => $contentType,
            'HTTP_ACCEPT' => 'application/ld+json',
        ];

        if (null !== $this->jwtToken) {
            $headers['HTTP_AUTHORIZATION'] = 'Bearer '.$this->jwtToken;
        }

        return $headers;
    }

    /**
     * @return AbstractBrowser<object, object>
     */
    private function getClient(): AbstractBrowser
    {
        $driver = $this->session->getDriver();

        if (!$driver instanceof BrowserKitDriver) {
            throw new RuntimeException('Driver must be BrowserKitDriver');
        }

        return $driver->getClient();
    }
}
