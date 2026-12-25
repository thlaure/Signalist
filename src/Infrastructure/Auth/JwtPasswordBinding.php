<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

use App\Entity\User;

use function is_string;

use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTAuthenticatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Lexik\Bundle\JWTAuthenticationBundle\Exception\InvalidTokenException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/** Ties each JWT to the current password, so changing it signs every session out. */
final readonly class JwtPasswordBinding
{
    private const string CLAIM = 'pwd';

    private const string CONTEXT = 'jwt-password';

    public function __construct(private string $appSecret)
    {
    }

    #[AsEventListener(event: Events::JWT_CREATED)]
    public function onCreated(JWTCreatedEvent $event): void
    {
        $user = $event->getUser();

        if ($user instanceof User) {
            $event->setData([...$event->getData(), self::CLAIM => $this->fingerprint($user)]);
        }
    }

    #[AsEventListener(event: Events::JWT_AUTHENTICATED)]
    public function onAuthenticated(JWTAuthenticatedEvent $event): void
    {
        $user = $event->getToken()->getUser();

        if (!$user instanceof User) {
            return;
        }

        $claim = $event->getPayload()[self::CLAIM] ?? null;

        if (!is_string($claim) || !hash_equals($this->fingerprint($user), $claim)) {
            throw new InvalidTokenException('The password has changed since this token was issued.');
        }
    }

    private function fingerprint(User $user): string
    {
        return hash_hmac('sha256', self::CONTEXT.'|'.$user->getPassword(), $this->appSecret);
    }
}
