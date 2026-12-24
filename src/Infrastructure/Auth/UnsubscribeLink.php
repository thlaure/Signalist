<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

use App\Domain\Privacy\Port\UnsubscribeLinkInterface;
use App\Domain\Privacy\Port\UnsubscribeSignatureInterface;
use App\Entity\User;

/** Links never expire: an old email must still let its reader unsubscribe. */
final readonly class UnsubscribeLink implements UnsubscribeLinkInterface, UnsubscribeSignatureInterface
{
    private const string CONTEXT = 'unsubscribe-newsletter';

    public function __construct(
        private string $appSecret,
        private string $frontendUrl,
        private string $backendUrl,
    ) {
    }

    public function pageUrl(User $user): string
    {
        return rtrim($this->frontendUrl, '/').'/unsubscribe?'.$this->query($user);
    }

    public function oneClickUrl(User $user): string
    {
        return rtrim($this->backendUrl, '/').'/api/v1/unsubscribe?'.$this->query($user);
    }

    public function isValid(User $user, string $signature): bool
    {
        return hash_equals($this->sign($user), $signature);
    }

    private function query(User $user): string
    {
        return http_build_query([
            'userId' => $user->getId()->toRfc4122(),
            'signature' => $this->sign($user),
        ]);
    }

    private function sign(User $user): string
    {
        return hash_hmac('sha256', self::CONTEXT.'|'.$user->getId()->toRfc4122(), $this->appSecret);
    }
}
