<?php

declare(strict_types=1);

namespace App\Tests\Integration\Auth;

use App\Domain\Auth\Message\SendPasswordResetEmailMessage;
use App\Domain\Auth\MessageHandler\SendPasswordResetEmailMessageHandler;
use App\Domain\Auth\Port\PasswordResetLinkInterface;
use App\Domain\Auth\Service\AccountEmailFactory;
use App\Domain\Privacy\Handler\PrivacyHandler;
use App\Domain\Privacy\Port\UnsubscribeLinkInterface;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Entity\User;
use App\Entity\UserConsent;
use App\Infrastructure\EventListener\MvpScopeListener;
use App\Infrastructure\Persistence\Auth\DoctrineUserRepository;
use App\Tests\Integration\DatabaseTestCase;
use DateTimeImmutable;

use function is_array;

use const JSON_THROW_ON_ERROR;
use const PHP_URL_PATH;
use const PHP_URL_QUERY;

use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final class AccountApiTest extends DatabaseTestCase
{
    private const string EMAIL = 'owner@example.test';

    private const string PASSWORD = 'old password';

    private KernelBrowser $client;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = new User()->setEmail(self::EMAIL)->setEmailVerifiedAt(new DateTimeImmutable());
        $this->owner->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($this->owner, self::PASSWORD));
        $this->entityManager->persist($this->owner);
        $this->entityManager->flush();
        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $this->client = new KernelBrowser(self::$kernel);
        // Rate limits live in memory for the life of the kernel.
        $this->client->disableReboot();
        self::getContainer()->get(EventDispatcherInterface::class)->addListener('kernel.request', new MvpScopeListener(true)->request(...), 240);
    }

    public function testUsingTheAppIsRememberedOnceADay(): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement("UPDATE \"user\" SET last_active_at = '2024-01-01', inactivity_warned_at = '2025-12-01'");
        $this->entityManager->clear();
        $this->assertSame(200, $this->profileStatus($this->login(self::PASSWORD)));
        $this->assertSame([['today' => true, 'inactivity_warned_at' => null]], $connection->fetchAllAssociative("SELECT last_active_at > NOW() - INTERVAL '1 day' AS today, inactivity_warned_at FROM \"user\""));
    }

    public function testForgotPasswordAnswersTheSameForKnownAndUnknownEmails(): void
    {
        foreach ([self::EMAIL, 'unknown@example.test'] as $email) {
            $this->assertSame(['sent' => true], $this->post('/auth/forgot-password', ['email' => $email], 200));
            $transport = self::getContainer()->get('messenger.transport.async');
            $this->assertInstanceOf(InMemoryTransport::class, $transport);
            $messages = $transport->getSent();
            $this->assertCount(1, $messages);
            $message = $messages[0]->getMessage();
            $this->assertInstanceOf(SendPasswordResetEmailMessage::class, $message);
            // The email is all the queue may hold: no link, no secret.
            $this->assertSame(['email' => $email], get_object_vars($message));
            $transport->reset();
        }
    }

    public function testResetChangesThePasswordOnceAndSignsOldSessionsOut(): void
    {
        $token = $this->login(self::PASSWORD);
        $this->assertSame(200, $this->profileStatus($token));
        $link = $this->resetParameters();

        $this->assertSame(['reset' => true], $this->post('/auth/reset-password', [...$link, 'password' => 'new password'], 200));
        $this->assertSame(401, $this->profileStatus($token));
        $this->post('/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD], 401);
        $this->assertSame(200, $this->profileStatus($this->login('new password')));

        $problem = $this->post('/auth/reset-password', [...$link, 'password' => 'another password'], 400);
        $this->assertSame('https://signalist.app/problems/invalid-reset-link', $problem['type']);
    }

    public function testDamagedResetLinkAndWeakPasswordAreRefused(): void
    {
        $link = $this->resetParameters();
        $this->post('/auth/reset-password', [...$link, 'userId' => 'truncated', 'password' => 'new password'], 400);
        $this->post('/auth/reset-password', [...$link, 'signature' => '', 'password' => 'new password'], 400);
        $this->post('/auth/reset-password', [...$link, 'password' => 'short'], 422);
        $this->post('/auth/reset-password', [...$link, 'password' => str_repeat('a', 4097)], 422);
        $this->login(self::PASSWORD);
    }

    public function testRepeatedLoginFailuresAreBlockedWithoutTrustingForwardedIps(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->client->setServerParameter('HTTP_X_FORWARDED_FOR', '198.51.100.'.$i);
            $this->post('/auth/login', ['email' => self::EMAIL, 'password' => 'wrong password'], 401);
        }
        $this->assertTooManyRequests('/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);

        // Another account on the same IP still works.
        $this->post('/auth/login', ['email' => 'other@example.test', 'password' => 'wrong password'], 401);
    }

    public function testSuccessfulLoginsDoNotUseTheQuota(): void
    {
        for ($i = 0; $i < 35; ++$i) {
            $this->login(self::PASSWORD);
        }
        for ($i = 0; $i < 3; ++$i) {
            for ($j = 0; $j < 4; ++$j) {
                $this->post('/auth/login', ['email' => self::EMAIL, 'password' => 'wrong password'], 401);
            }
            $this->login(self::PASSWORD);
        }
    }

    public function testResettingThePasswordLiftsTheLoginBlock(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->post('/auth/login', ['email' => self::EMAIL, 'password' => 'wrong password'], 401);
        }
        $this->post('/auth/reset-password', [...$this->resetParameters(), 'password' => 'new password'], 200);
        $this->login('new password');
    }

    public function testRegisterForgotResendAndResetAreLimited(): void
    {
        for ($i = 0; $i < 10; ++$i) {
            $this->post('/auth/register', ['email' => 'new'.$i.'@example.test', 'password' => 'password'], 201);
            $this->post('/auth/reset-password', ['userId' => 'x', 'expiresAt' => 1, 'signature' => 'x', 'password' => 'password'], 400);
        }
        $this->assertTooManyRequests('/auth/register', ['email' => 'last@example.test', 'password' => 'password']);
        $this->assertTooManyRequests('/auth/reset-password', [...$this->resetParameters(), 'password' => 'password']);

        foreach (['/auth/forgot-password', '/auth/resend-verification'] as $path) {
            for ($i = 0; $i < 5; ++$i) {
                $this->post($path, ['email' => 'unknown@example.test'], 200);
            }
            $this->assertTooManyRequests($path, ['email' => 'unknown@example.test']);
        }
    }

    public function testLoginResendAndResetActOnTheSameAccount(): void
    {
        $old = new User()->setEmail('Owner@example.test')->setPassword('unusable');
        $this->entityManager->persist($old);
        $this->entityManager->flush();
        $this->entityManager->getConnection()->executeStatement('UPDATE "user" SET created_at = \'2020-01-01\' WHERE email = \'Owner@example.test\'');
        $typed = 'OWNER@example.test';

        // All three pick the verified account: login works, nothing is left to verify, the link is for it.
        $this->post('/auth/login', ['email' => $typed, 'password' => self::PASSWORD], 200);
        $this->post('/auth/resend-verification', ['email' => $typed], 200);
        $transport = self::getContainer()->get('messenger.transport.async');
        $this->assertInstanceOf(InMemoryTransport::class, $transport);
        $this->assertSame([], $transport->getSent());

        $link = $this->createMock(PasswordResetLinkInterface::class);
        $link->expects($this->once())->method('generate')
            ->with($this->callback(static fn (User $user): bool => self::EMAIL === $user->getEmail()))
            ->willReturn('https://example.test');
        new SendPasswordResetEmailMessageHandler(
            $link,
            new DoctrineUserRepository($this->entityManager),
            new AccountEmailFactory('sender@example.test'),
            $this->createMock(MailerInterface::class),
        )(new SendPasswordResetEmailMessage($typed));
    }

    public function testLimitersAreLocked(): void
    {
        foreach (['login_account', 'login_ip', 'register', 'reset_password', 'account_mail_ip', 'account_mail_recipient'] as $name) {
            $factory = self::getContainer()->get('limiter.'.$name);
            $this->assertInstanceOf(RateLimiterFactory::class, $factory);
            $this->assertInstanceOf(LockFactory::class, new ReflectionProperty($factory, 'lockFactory')->getValue($factory));
        }
    }

    public function testOneClickUnsubscribeOnlyActsOnPostAndIsIdempotent(): void
    {
        $privacy = self::getContainer()->get(PrivacyHandler::class);
        $privacy->consent($this->owner, 'newsletter', true);
        $privacy->consent($this->owner, 'external_ai', true);
        $url = self::getContainer()->get(UnsubscribeLinkInterface::class)->oneClickUrl($this->owner);
        $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

        $this->client->request(Request::METHOD_GET, $path);
        $this->assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        $this->client->request(Request::METHOD_POST, $path.'0');
        $this->assertSame(Response::HTTP_BAD_REQUEST, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        $this->assertTrue($this->allows('newsletter'));

        for ($i = 0; $i < 2; ++$i) {
            $this->client->request(Request::METHOD_POST, $path, ['List-Unsubscribe' => 'One-Click']);
            $this->assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
            $this->assertSame('{"unsubscribed":true}', $this->client->getResponse()->getContent());
        }
        $this->assertFalse($this->allows('newsletter'));
        $this->assertTrue($this->allows('external_ai'));
        $this->assertSame(2, $this->entityManager->getRepository(UserConsent::class)->count(['user' => $this->owner->getId(), 'purpose' => 'newsletter']));
    }

    public function testUnsubscribeWhileProcessingIsRestrictedSurvivesTheEndOfTheRestriction(): void
    {
        $privacy = self::getContainer()->get(PrivacyHandler::class);
        $privacy->consent($this->owner, 'newsletter', true);
        $privacy->restrict($this->owner, true);
        $url = self::getContainer()->get(UnsubscribeLinkInterface::class)->oneClickUrl($this->owner);
        $this->client->request(Request::METHOD_POST, $url);
        $this->assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());

        $owner = $this->reload();
        self::getContainer()->get(PrivacyHandler::class)->restrict($owner, false);
        $this->assertFalse($this->allows('newsletter'));
    }

    public function testLocaleIsChosenAtSignupThenEditableAndExported(): void
    {
        $this->post('/auth/register', ['email' => 'fr@example.test', 'password' => 'password', 'locale' => 'fr'], 201);
        $this->post('/auth/register', ['email' => 'de@example.test', 'password' => 'password', 'locale' => 'de'], 422);
        $registered = $this->entityManager->getRepository(User::class)->findOneBy(['email' => 'fr@example.test']);
        $this->assertSame('fr', $registered?->getLocale());

        $this->client->setServerParameter('HTTP_AUTHORIZATION', 'Bearer '.$this->login(self::PASSWORD));
        $this->assertSame('en', $this->api('GET', '/user/profile', null, 200)['locale']);
        $this->assertSame('fr', $this->api('PUT', '/user/profile', ['displayName' => 'Owner', 'locale' => 'fr'], 200)['locale']);
        $this->assertSame('fr', $this->api('PUT', '/user/profile', ['displayName' => 'Owner'], 200)['locale']);
        $this->api('PUT', '/user/profile', ['displayName' => 'Owner', 'locale' => 'de'], 422);
        $profile = $this->api('GET', '/user/data-export', null, 200)['profile'];
        $this->assertIsArray($profile);
        $this->assertSame('fr', $profile['locale']);
    }

    private function login(string $password): string
    {
        $token = $this->post('/auth/login', ['email' => self::EMAIL, 'password' => $password], 200)['token'];
        $this->assertIsString($token);

        return $token;
    }

    private function profileStatus(string $token): int
    {
        $this->client->request(Request::METHOD_GET, '/api/v1/user/profile', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);

        return $this->client->getResponse()->getStatusCode();
    }

    /** @return array{userId: string, expiresAt: int, signature: string} */
    private function resetParameters(): array
    {
        $url = self::getContainer()->get(PasswordResetLinkInterface::class)->generate($this->reload());
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertIsString($query['userId'] ?? null);
        $this->assertIsString($query['expiresAt'] ?? null);
        $this->assertIsString($query['signature'] ?? null);

        return ['userId' => $query['userId'], 'expiresAt' => (int) $query['expiresAt'], 'signature' => $query['signature']];
    }

    private function reload(): User
    {
        $this->entityManager->clear();
        $owner = $this->entityManager->find(User::class, $this->owner->getId());
        $this->assertInstanceOf(User::class, $owner);

        return $owner;
    }

    private function allows(string $purpose): bool
    {
        return new ConsentPolicy($this->entityManager)->allows($this->reload(), $purpose);
    }

    /** @param array<string, mixed> $body */
    private function assertTooManyRequests(string $path, array $body): void
    {
        $problem = $this->post($path, $body, 429);
        $response = $this->client->getResponse();
        $this->assertSame(429, $problem['status']);
        $this->assertSame('application/problem+json', $response->headers->get('Content-Type'));
        $this->assertGreaterThanOrEqual(1, (int) $response->headers->get('Retry-After'));
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string|int, mixed>
     */
    private function post(string $path, array $body, int $status): array
    {
        return $this->api('POST', $path, $body, $status);
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string|int, mixed>
     */
    private function api(string $method, string $path, ?array $body, int $status): array
    {
        $this->client->request(
            $method,
            '/api/v1'.$path,
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: null === $body ? null : json_encode($body, JSON_THROW_ON_ERROR),
        );
        $response = $this->client->getResponse();
        $this->assertSame($status, $response->getStatusCode(), $response->getContent() ?: '');
        $data = json_decode($response->getContent() ?: '{}', true);

        return is_array($data) ? $data : [];
    }
}
