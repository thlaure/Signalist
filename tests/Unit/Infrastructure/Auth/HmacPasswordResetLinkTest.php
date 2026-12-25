<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Auth;

use App\Entity\User;
use App\Infrastructure\Auth\HmacEmailVerificationTokenGenerator;
use App\Infrastructure\Auth\HmacPasswordResetLink;
use App\Infrastructure\Auth\UnsubscribeLink;

use const PHP_URL_QUERY;

use PHPUnit\Framework\TestCase;

final class HmacPasswordResetLinkTest extends TestCase
{
    private const string SECRET = 'test-secret';

    private HmacPasswordResetLink $link;

    private User $user;

    protected function setUp(): void
    {
        $this->link = new HmacPasswordResetLink(self::SECRET, 'https://app.example.com/');
        $this->user = new User()->setEmail('owner@example.com')->setPassword('old-hash');
    }

    public function testLinkPointsToTheResetPageAndExpiresAfterOneHour(): void
    {
        $url = $this->link->generate($this->user);
        [$expiresAt, $signature] = $this->parameters($url);

        $this->assertStringStartsWith('https://app.example.com/reset-password?userId='.$this->user->getId()->toRfc4122(), $url);
        $this->assertEqualsWithDelta(time() + 3600, $expiresAt, 2);
        $this->assertTrue($this->link->isValid($this->user, $expiresAt, $signature));
    }

    public function testChangingThePasswordVoidsTheLink(): void
    {
        [$expiresAt, $signature] = $this->parameters($this->link->generate($this->user));
        $this->user->setPassword('new-hash');

        $this->assertFalse($this->link->isValid($this->user, $expiresAt, $signature));
    }

    public function testLinkIsBoundToItsUserAndExpiry(): void
    {
        [$expiresAt, $signature] = $this->parameters($this->link->generate($this->user));
        $other = new User()->setEmail('other@example.com')->setPassword('old-hash');

        $this->assertFalse($this->link->isValid($other, $expiresAt, $signature));
        $this->assertFalse($this->link->isValid($this->user, $expiresAt + 1, $signature));
        $this->assertFalse($this->link->isValid($this->user, $expiresAt, ''));
    }

    public function testExpiredLinkIsRejectedEvenWithACorrectSignature(): void
    {
        $expiresAt = time() - 1;
        $payload = 'password-reset|'.$this->user->getId()->toRfc4122().'|'.$expiresAt.'|old-hash';

        $this->assertFalse($this->link->isValid($this->user, $expiresAt, hash_hmac('sha256', $payload, self::SECRET)));
    }

    public function testSignaturesOfOtherLinksAreRejected(): void
    {
        $verification = new HmacEmailVerificationTokenGenerator(self::SECRET, 'https://app.example.com')
            ->generateSignedUrl($this->user->getId()->toRfc4122(), $this->user->getEmail());
        [$expiresAt, $signature] = $this->parameters($verification);
        $this->assertFalse($this->link->isValid($this->user, $expiresAt, $signature));

        $unsubscribe = new UnsubscribeLink(self::SECRET, 'https://app.example.com', 'https://api.example.com');
        [, $signature] = $this->parameters($unsubscribe->pageUrl($this->user));
        $this->assertFalse($this->link->isValid($this->user, time() + 60, $signature));
    }

    /** @return array{int, string} */
    private function parameters(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $expiresAt = $query['expiresAt'] ?? '0';
        $signature = $query['signature'] ?? '';
        $this->assertIsString($expiresAt);
        $this->assertIsString($signature);

        return [(int) $expiresAt, $signature];
    }
}
