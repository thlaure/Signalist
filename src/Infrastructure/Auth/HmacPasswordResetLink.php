<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

use App\Domain\Auth\Port\PasswordResetLinkInterface;
use App\Entity\User;

use function sprintf;

/** The signature covers the current password hash: changing the password voids every earlier link. */
final readonly class HmacPasswordResetLink implements PasswordResetLinkInterface
{
    private const string CONTEXT = 'password-reset';

    private const int TTL_SECONDS = 3600;

    public function __construct(
        private string $appSecret,
        private string $frontendUrl,
    ) {
    }

    public function generate(User $user): string
    {
        $expiresAt = time() + self::TTL_SECONDS;

        return sprintf(
            '%s/reset-password?%s',
            rtrim($this->frontendUrl, '/'),
            http_build_query([
                'userId' => $user->getId()->toRfc4122(),
                'expiresAt' => $expiresAt,
                'signature' => $this->sign($user, $expiresAt),
            ]),
        );
    }

    public function isValid(User $user, int $expiresAt, string $signature): bool
    {
        return $expiresAt >= time() && hash_equals($this->sign($user, $expiresAt), $signature);
    }

    private function sign(User $user, int $expiresAt): string
    {
        $payload = sprintf(
            '%s|%s|%d|%s',
            self::CONTEXT,
            $user->getId()->toRfc4122(),
            $expiresAt,
            $user->getPassword(),
        );

        return hash_hmac('sha256', $payload, $this->appSecret);
    }
}
