<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

use DateTimeImmutable;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** Attempt limits of the public account endpoints. Limits live in config/packages/rate_limiter.yaml. */
final readonly class AuthRateLimiter
{
    public function __construct(
        private RateLimiterFactoryInterface $loginAccountLimiter,
        private RateLimiterFactoryInterface $loginIpLimiter,
        private RateLimiterFactoryInterface $registerLimiter,
        private RateLimiterFactoryInterface $resetPasswordLimiter,
        private RateLimiterFactoryInterface $accountMailIpLimiter,
        private RateLimiterFactoryInterface $accountMailRecipientLimiter,
    ) {
    }

    /**
     * Uses one attempt before the password is checked, so parallel guesses cannot
     * all pass on the same count. Call releaseLogin() when the password is right.
     */
    public function consumeLogin(Request $request, string $email): void
    {
        $ipLimiter = $this->loginIp($request);
        $this->consume($ipLimiter);
        $limit = $this->loginAccount($request, $email)->consume();

        if (!$limit->isAccepted()) {
            // No password was tried: a blocked account must not block its whole network.
            $this->giveBack($ipLimiter);
            $this->reject($limit->getRetryAfter());
        }
    }

    /**
     * Forgets the failures of this account, but only gives its own attempt back to the
     * IP: otherwise one valid account would allow endless guesses on the others.
     */
    public function releaseLogin(Request $request, string $email): void
    {
        $this->giveBack($this->loginIp($request));
        $this->clearLoginFailures($request, $email);
    }

    public function clearLoginFailures(Request $request, string $email): void
    {
        $this->loginAccount($request, $email)->reset();
    }

    public function consumeRegister(Request $request): void
    {
        $this->consume($this->registerLimiter->create($this->client($request)));
    }

    public function consumeResetPassword(Request $request): void
    {
        $this->consume($this->resetPasswordLimiter->create($this->client($request)));
    }

    public function consumeForgotPassword(Request $request, string $email): void
    {
        $this->consumeAccountMail('forgot-password', $request, $email);
    }

    public function consumeResendVerification(Request $request, string $email): void
    {
        $this->consumeAccountMail('resend-verification', $request, $email);
    }

    /** The recipient limit applies to unknown emails too, so a 429 reveals nothing. */
    private function consumeAccountMail(string $action, Request $request, string $email): void
    {
        $this->consume($this->accountMailIpLimiter->create($this->key($action, $this->client($request))));
        $this->consume($this->accountMailRecipientLimiter->create($this->key($action, $this->normalize($email))));
    }

    private function loginIp(Request $request): LimiterInterface
    {
        return $this->loginIpLimiter->create($this->client($request));
    }

    private function loginAccount(Request $request, string $email): LimiterInterface
    {
        return $this->loginAccountLimiter->create($this->key($this->normalize($email), $this->client($request)));
    }

    private function consume(LimiterInterface $limiter): void
    {
        $limit = $limiter->consume();

        if (!$limit->isAccepted()) {
            $this->reject($limit->getRetryAfter());
        }
    }

    /** The sliding window accepts a negative hit and never goes below zero. */
    private function giveBack(LimiterInterface $limiter): void
    {
        $limiter->consume(-1);
    }

    private function reject(DateTimeImmutable $retryAfter): never
    {
        throw new TooManyRequestsHttpException(
            max(1, $retryAfter->getTimestamp() - time()),
            'Too many attempts. Please retry later.',
        );
    }

    private function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /** An IPv6 customer owns a whole /64, so the last 8 bytes are ignored. IPv4 is kept whole. */
    private function client(Request $request): string
    {
        $ip = $request->getClientIp();

        return $this->key(null === $ip ? 'unknown' : IpUtils::anonymize($ip, 0, 8));
    }

    /** Hashed so that no email or IP is stored in clear in the cache. */
    private function key(string ...$parts): string
    {
        return hash('sha256', implode('|', $parts));
    }
}
