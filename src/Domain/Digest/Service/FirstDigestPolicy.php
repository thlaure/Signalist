<?php

declare(strict_types=1);

namespace App\Domain\Digest\Service;

use App\Domain\Auth\Exception\EmailNotVerifiedException;
use App\Domain\Digest\Exception\FirstDigestUnavailableException;
use App\Domain\Privacy\Exception\ConsentRequiredException;
use App\Domain\Privacy\Exception\ProcessingRestrictedException;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Entity\Feed;
use App\Entity\User;
use App\Entity\WeeklyDigest;
use App\Infrastructure\Exception\ProblemException;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/** Decides whether a new user may get a digest now instead of waiting for Monday. */
final readonly class FirstDigestPolicy
{
    public function __construct(private EntityManagerInterface $em, private SourcePolicy $sources, private ConsentPolicy $consent)
    {
    }

    public function allows(User $user): bool
    {
        return !$this->refusal($user) instanceof ProblemException;
    }

    /** The reason to refuse, or null when a first digest can be generated. */
    public function refusal(User $user): ?ProblemException
    {
        $sources = $this->sources->selected($user);

        return match (true) {
            $user->isProcessingRestricted() => new ProcessingRestrictedException(),
            !$user->isEmailVerified() => new EmailNotVerifiedException(),
            !$this->consent->allows($user, 'newsletter') => new ConsentRequiredException('newsletter'),
            !$this->consent->allows($user, 'external_ai') => new ConsentRequiredException('external_ai'),
            $this->hasDigest($user) => FirstDigestUnavailableException::alreadyServed(),
            [] === $sources => FirstDigestUnavailableException::noSource(),
            $this->sources->needsSelection($user) => FirstDigestUnavailableException::selectionRequired(),
            !array_all($sources, $this->wasRead(...)) => FirstDigestUnavailableException::sourceNotRead(),
            default => null,
        };
    }

    /** An empty or failed edition was never sent: it gives the user nothing, so it does not use up their first digest. */
    private function hasDigest(User $user): bool
    {
        return 0 < (int) $this->em->createQuery('SELECT COUNT(d.id) FROM '.WeeklyDigest::class.' d WHERE d.owner = :owner AND d.status NOT IN (:unsent)')
            ->setParameter('owner', $user)->setParameter('unsent', ['empty', 'failed'])->getSingleScalarResult();
    }

    private function wasRead(Feed $feed): bool
    {
        return $feed->getLastFetchedAt() instanceof DateTimeImmutable || Feed::STATUS_ERROR === $feed->getStatus();
    }
}
