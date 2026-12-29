<?php

declare(strict_types=1);

namespace App\Domain\Privacy\Service;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/** Remembers that an account is used, so that it is not erased. */
final readonly class AccountActivity
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function record(User $user): void
    {
        $now = new DateTimeImmutable();

        // Once a day is precise enough, and spares a write on each request.
        if (!$user->getInactivityWarnedAt() instanceof DateTimeImmutable && $user->getLastActiveAt() > $now->modify('-1 day')) {
            return;
        }
        $this->em->createQuery('UPDATE '.User::class.' u SET u.lastActiveAt = :now, u.inactivityWarnedAt = NULL WHERE u = :user')->setParameter('now', $now)->setParameter('user', $user)->execute();
    }
}
