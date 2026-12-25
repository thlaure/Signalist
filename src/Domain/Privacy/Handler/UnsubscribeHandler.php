<?php

declare(strict_types=1);

namespace App\Domain\Privacy\Handler;

use App\Domain\Auth\Port\UserRepositoryInterface;
use App\Domain\Privacy\Exception\InvalidUnsubscribeLinkException;
use App\Domain\Privacy\Port\UnsubscribeSignatureInterface;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Entity\User;

/** Withdraws the newsletter consent from a signed link. Repeating the call changes nothing. */
final readonly class UnsubscribeHandler
{
    private const string PURPOSE = 'newsletter';

    public function __construct(
        private UserRepositoryInterface $users,
        private UnsubscribeSignatureInterface $signature,
        private ConsentPolicy $consentPolicy,
        private PrivacyHandler $privacy,
    ) {
    }

    public function __invoke(string $userId, string $signature): void
    {
        $user = $this->users->find($userId);

        if (!$user instanceof User || !$this->signature->isValid($user, $signature)) {
            throw new InvalidUnsubscribeLinkException();
        }

        if ($this->consentPolicy->isGranted($user, self::PURPOSE)) {
            $this->privacy->consent($user, self::PURPOSE, false);
        }
    }
}
