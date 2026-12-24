<?php

declare(strict_types=1);

namespace App\Domain\Agent\Handler;

use App\Domain\Auth\Port\AgentKeyRevokerInterface;
use App\Domain\Billing\Exception\PlanLimitReachedException;
use App\Entity\AgentKey;
use App\Entity\User;

use function count;

use const DATE_ATOM;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

final readonly class AgentKeyHandler implements AgentKeyRevokerInterface
{
    /** Makes a leaked key easy to recognize, for people and for secret scanners. */
    public const string PREFIX = 'signalist_';

    private const int MAX_KEYS = 5;

    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** @return list<AgentKey> */
    public function list(User $user): array
    {
        return $this->em->getRepository(AgentKey::class)->findBy(['owner' => $user], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    /** @return array{AgentKey, string} the key and its secret, which cannot be read again */
    public function create(User $user, string $name): array
    {
        $token = self::PREFIX.bin2hex(random_bytes(32));
        $key = $this->em->wrapInTransaction(function () use ($user, $name, $token): AgentKey {
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE);

            if (count($this->list($user)) >= self::MAX_KEYS) {
                throw new PlanLimitReachedException('agent keys');
            }
            $key = new AgentKey($user, trim($name), $token);
            $this->em->persist($key);

            return $key;
        });

        return [$key, $token];
    }

    public function revoke(User $user, string $id): void
    {
        $key = Uuid::isValid($id) ? $this->em->getRepository(AgentKey::class)->findOneBy(['id' => Uuid::fromString($id), 'owner' => $user]) : null;

        if (!$key instanceof AgentKey) {
            throw new NotFoundHttpException();
        }
        $this->em->remove($key);
        $this->em->flush();
    }

    public function revokeAll(User $user): void
    {
        $this->em->createQuery('DELETE FROM '.AgentKey::class.' k WHERE k.owner = :user')->setParameter('user', $user)->execute();
    }

    /** @return array<string, mixed> */
    public static function output(AgentKey $key): array
    {
        return [
            'id' => $key->getId()->toRfc4122(),
            'name' => $key->getName(),
            'createdAt' => $key->getCreatedAt()->format(DATE_ATOM),
            'expiresAt' => $key->getExpiresAt()->format(DATE_ATOM),
            'lastUsedAt' => $key->getLastUsedAt()?->format(DATE_ATOM),
        ];
    }
}
