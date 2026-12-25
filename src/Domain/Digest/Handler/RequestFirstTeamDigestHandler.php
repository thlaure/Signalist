<?php

declare(strict_types=1);

namespace App\Domain\Digest\Handler;

use App\Domain\Digest\Message\GenerateWeeklyDigestMessage;
use App\Domain\Digest\Service\FirstDigestPolicy;
use App\Entity\Organization;
use App\Entity\User;
use App\Entity\WeeklyDigest;
use App\Infrastructure\Exception\ProblemException;

use function count;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

use function in_array;

use Symfony\Component\Messenger\MessageBusInterface;

/** Queues the first digest of a team: one copy for each member who turned the email on. */
final readonly class RequestFirstTeamDigestHandler
{
    public function __construct(private EntityManagerInterface $em, private FirstDigestPolicy $policy, private MessageBusInterface $bus)
    {
    }

    /** @return int how many members will get it */
    public function __invoke(Organization $team): int
    {
        $digests = $this->em->wrapInTransaction(function () use ($team): array {
            // Simultaneous requests wait here, so the second one sees the digests of the first one.
            $this->em->refresh($team, LockMode::PESSIMISTIC_WRITE);
            $refusal = $this->policy->teamRefusal($team);

            if ($refusal instanceof ProblemException) {
                throw $refusal;
            }
            $recipients = $this->policy->recipients($team);
            $this->forgetCopiesOfOthers($team, $recipients);
            $digests = array_map(fn (User $user): WeeklyDigest => $this->queued($user, $team), $recipients);
            array_walk($digests, function (WeeklyDigest $digest): void {
                $digest->dispatched();
                $this->em->persist($digest);
            });

            return $digests;
        });

        foreach ($digests as $digest) {
            $this->bus->dispatch(new GenerateWeeklyDigestMessage($digest->getId()->toRfc4122()));
        }

        return count($digests);
    }

    /**
     * The tries of all the copies are counted together: those of a member who left would block the new edition.
     *
     * @param list<User> $recipients
     */
    private function forgetCopiesOfOthers(Organization $team, array $recipients): void
    {
        foreach ($this->em->getRepository(WeeklyDigest::class)->findBy(['organization' => $team, 'kind' => WeeklyDigest::KIND_FIRST]) as $copy) {
            if (!in_array($copy->getOwner(), $recipients, true)) {
                $this->em->remove($copy);
            }
        }
    }

    /** Only empty and failed editions get here: try those again instead of piling them up. */
    private function queued(User $user, Organization $team): WeeklyDigest
    {
        $today = new DateTimeImmutable('now', new DateTimeZone('UTC'))->format('Y-m-d');
        $previous = $this->em->getRepository(WeeklyDigest::class)->findOneBy(['owner' => $user, 'organization' => $team, 'kind' => WeeklyDigest::KIND_FIRST]);

        if (!$previous instanceof WeeklyDigest) {
            return new WeeklyDigest($user, $today, WeeklyDigest::KIND_FIRST, $team);
        }
        $previous->restart($today);

        return $previous;
    }
}
