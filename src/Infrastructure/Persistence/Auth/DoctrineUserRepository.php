<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Auth;

use App\Domain\Auth\Port\UserRepositoryInterface;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineUserRepository implements UserRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function save(User $user): void
    {
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }

    public function find(string $id): ?User
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        return $this->entityManager->find(User::class, Uuid::fromString($id));
    }

    public function findByEmail(string $email): ?User
    {
        $email = trim($email);

        // Accounts created before emails were stored in lower case keep working. Two of them
        // may differ only by case: prefer the exact spelling, then a verified one, then the oldest.
        $user = $this->entityManager->createQueryBuilder()
            ->select('u')
            ->from(User::class, 'u')
            ->addSelect('CASE WHEN u.email = :exact THEN 0 ELSE 1 END AS HIDDEN spellingRank')
            ->addSelect('CASE WHEN u.emailVerifiedAt IS NOT NULL THEN 0 ELSE 1 END AS HIDDEN verifiedRank')
            ->where('LOWER(u.email) = :normalized')
            ->orderBy('spellingRank')
            ->addOrderBy('verifiedRank')
            ->addOrderBy('u.createdAt')
            ->addOrderBy('u.id')
            ->setParameter('exact', $email)
            ->setParameter('normalized', mb_strtolower($email))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $user instanceof User ? $user : null;
    }
}
