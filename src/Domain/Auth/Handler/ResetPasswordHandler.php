<?php

declare(strict_types=1);

namespace App\Domain\Auth\Handler;

use App\Domain\Auth\Command\ResetPasswordCommand;
use App\Domain\Auth\Exception\InvalidResetLinkException;
use App\Domain\Auth\Port\PasswordResetLinkInterface;
use App\Domain\Auth\Port\UserRepositoryInterface;
use App\Entity\User;
use DateTimeImmutable;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final readonly class ResetPasswordHandler
{
    public function __construct(
        private PasswordResetLinkInterface $resetLink,
        private UserRepositoryInterface $userRepository,
        private UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function __invoke(ResetPasswordCommand $command): User
    {
        $user = $this->userRepository->find($command->userId);

        if (!$user instanceof User
            || $user->isDeleted()
            || !$this->resetLink->isValid($user, $command->expiresAt, $command->signature)
        ) {
            throw new InvalidResetLinkException();
        }

        $now = new DateTimeImmutable();
        $user->setPassword($this->passwordHasher->hashPassword($user, $command->password));
        $user->setUpdatedAt($now);

        // The link was only sent to this mailbox, so using it proves the same
        // thing as the verification link. Requiring both would lock people out.
        if (!$user->isEmailVerified()) {
            $user->setEmailVerifiedAt($now);
        }

        $this->userRepository->save($user);

        return $user;
    }
}
