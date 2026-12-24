<?php

declare(strict_types=1);

namespace App\Domain\Digest\Handler;

use App\Domain\Digest\Message\GenerateWeeklyDigestMessage;
use App\Domain\Digest\Service\FirstDigestPolicy;
use App\Entity\User;
use App\Entity\WeeklyDigest;
use App\Infrastructure\Exception\ProblemException;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class RequestFirstDigestHandler
{
    public function __construct(private EntityManagerInterface $em, private FirstDigestPolicy $policy, private MessageBusInterface $bus)
    {
    }

    public function __invoke(User $user): WeeklyDigest
    {
        $digest = $this->em->wrapInTransaction(function () use ($user): WeeklyDigest {
            // Simultaneous requests wait here, so the second one sees the digest of the first one.
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $refusal = $this->policy->refusal($user);

            if ($refusal instanceof ProblemException) {
                throw $refusal;
            }
            $digest = $this->queued($user);
            // The dispatcher takes over after this lease if the message below gets lost.
            $digest->dispatched();
            $this->em->persist($digest);

            return $digest;
        });
        $this->bus->dispatch(new GenerateWeeklyDigestMessage($digest->getId()->toRfc4122()));

        return $digest;
    }

    private function queued(User $user): WeeklyDigest
    {
        $today = new DateTimeImmutable('now', new DateTimeZone('UTC'))->format('Y-m-d');
        // The policy only lets empty and failed editions through: try that one again instead of piling them up.
        $previous = $this->em->getRepository(WeeklyDigest::class)->findOneBy(['owner' => $user, 'organization' => null, 'kind' => WeeklyDigest::KIND_FIRST]);

        if (!$previous instanceof WeeklyDigest) {
            return new WeeklyDigest($user, $today, WeeklyDigest::KIND_FIRST);
        }
        $previous->restart($today);

        return $previous;
    }
}
