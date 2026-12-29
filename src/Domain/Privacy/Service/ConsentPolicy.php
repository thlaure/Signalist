<?php

declare(strict_types=1);

namespace App\Domain\Privacy\Service;

use App\Entity\User;
use App\Entity\UserConsent;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ConsentPolicy
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function allows(User $user, string $purpose, ?DateTimeImmutable $notAfter = null): bool
    {
        if ($user->isDeleted() || $user->isProcessingRestricted()) {
            return false;
        }

        $consent = $this->latest($user, $purpose);

        return $consent instanceof UserConsent && $consent->isGranted() && (!$notAfter instanceof DateTimeImmutable || $consent->getCreatedAt() <= $notAfter);
    }

    /** The two choices an email with summaries needs. */
    public function allowsDigest(User $user, ?DateTimeImmutable $notAfter = null): bool
    {
        return $this->allows($user, 'newsletter', $notAfter) && $this->allows($user, 'external_ai', $notAfter);
    }

    /** The user's last recorded choice, even while their processing is restricted. */
    public function isGranted(User $user, string $purpose): bool
    {
        return true === $this->latest($user, $purpose)?->isGranted();
    }

    private function latest(User $user, string $purpose): ?UserConsent
    {
        return $this->entityManager->getRepository(UserConsent::class)
            ->findOneBy(['user' => $user, 'purpose' => $purpose], ['createdAt' => 'DESC', 'id' => 'DESC']);
    }
}
