<?php

declare(strict_types=1);

namespace App\Domain\Digest\Service;

use App\Domain\Auth\Exception\EmailNotVerifiedException;
use App\Domain\Digest\Exception\FirstDigestUnavailableException;
use App\Domain\Privacy\Exception\ConsentRequiredException;
use App\Domain\Privacy\Exception\ProcessingRestrictedException;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Entity\Feed;
use App\Entity\Organization;
use App\Entity\OrganizationMember;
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
        return match (true) {
            $user->isProcessingRestricted() => new ProcessingRestrictedException(),
            !$user->isEmailVerified() => new EmailNotVerifiedException(),
            !$this->consent->allows($user, 'newsletter') => new ConsentRequiredException('newsletter'),
            !$this->consent->allows($user, 'external_ai') => new ConsentRequiredException('external_ai'),
            default => $this->sourceRefusal($user),
        };
    }

    /** The same for a team. It goes to the members who turned the email on. */
    public function teamRefusal(Organization $team): ?ProblemException
    {
        return $this->sourceRefusal($team) ?? ([] === $this->recipients($team) ? new ConsentRequiredException('newsletter') : null);
    }

    /** @return list<User> */
    public function recipients(Organization $team): array
    {
        $users = $team->getMembers()->map(static fn (OrganizationMember $member): User => $member->getUser())->toArray();

        return array_values(array_filter($users, fn (User $user): bool => $user->isEmailVerified() && $this->consent->allows($user, 'newsletter') && $this->consent->allows($user, 'external_ai')));
    }

    private function sourceRefusal(User|Organization $scope): ?ProblemException
    {
        $sources = $this->sources->selected($scope);

        return match (true) {
            $this->hasDigest($scope) => FirstDigestUnavailableException::alreadyServed(),
            [] === $sources => FirstDigestUnavailableException::noSource(),
            $this->sources->needsSelection($scope) => FirstDigestUnavailableException::selectionRequired(),
            !array_all($sources, $this->wasRead(...)) => FirstDigestUnavailableException::sourceNotRead(),
            default => null,
        };
    }

    /** An empty or failed edition was never sent: it gives the user nothing, so it does not use up their first digest. */
    private function hasDigest(User|Organization $scope): bool
    {
        $condition = $scope instanceof Organization ? 'd.organization = :scope' : 'd.owner = :scope AND d.organization IS NULL';

        return 0 < (int) $this->em->createQuery('SELECT COUNT(d.id) FROM '.WeeklyDigest::class.' d WHERE '.$condition.' AND d.status NOT IN (:unsent)')
            ->setParameter('scope', $scope)->setParameter('unsent', ['empty', 'failed'])->getSingleScalarResult();
    }

    private function wasRead(Feed $feed): bool
    {
        return $feed->getLastFetchedAt() instanceof DateTimeImmutable || Feed::STATUS_ERROR === $feed->getStatus();
    }
}
