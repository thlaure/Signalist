<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

use App\Entity\AgentKey;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use SensitiveParameter;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/** Agent keys only open /mcp, which only reads. They are refused everywhere else. */
final readonly class AgentKeyAuthenticator implements AccessTokenHandlerInterface
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function getUserBadgeFrom(#[SensitiveParameter] string $accessToken): UserBadge
    {
        $key = $this->em->getRepository(AgentKey::class)->findOneBy(['tokenHash' => AgentKey::hash($accessToken)]);

        // A paused account sends nothing out: what an agent reads goes to its provider.
        if (!$key instanceof AgentKey || $key->isExpired() || $key->getOwner()->isProcessingRestricted()) {
            throw new BadCredentialsException('Unknown or expired agent key.');
        }
        // Once a minute is precise enough, and spares a write on each call.
        $this->em->createQuery('UPDATE '.AgentKey::class.' k SET k.lastUsedAt = :now WHERE k = :key AND (k.lastUsedAt IS NULL OR k.lastUsedAt < :before)')
            ->setParameter('now', new DateTimeImmutable())->setParameter('before', new DateTimeImmutable('-1 minute'))->setParameter('key', $key)->execute();

        return new UserBadge($key->getOwner()->getUserIdentifier(), static fn (): User => $key->getOwner());
    }
}
