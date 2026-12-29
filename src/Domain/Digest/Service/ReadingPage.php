<?php

declare(strict_types=1);

namespace App\Domain\Digest\Service;

use App\Domain\Digest\Handler\DigestHandler;
use App\Domain\Digest\Port\DigestIntelligenceInterface;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Entity\Feed;
use App\Entity\Organization;
use App\Entity\User;
use App\Entity\WeeklyDigest;

use const DATE_ATOM;

use DateTimeImmutable;

use function in_array;

/** Everything a reading page needs, already decided: the app only shows it. */
final readonly class ReadingPage
{
    public function __construct(
        private DigestHandler $digests,
        private FirstDigestPolicy $firstDigest,
        private SourcePolicy $sources,
        private ConsentPolicy $consent,
        private WeeklyPeriod $period,
        private DigestIntelligenceInterface $intelligence,
    ) {
    }

    /**
     * @return array{items: list<array<string, mixed>>, former: list<array<string, mixed>>, nextRunAt: ?string, setup: ?array<string, mixed>}
     */
    public function own(User $user): array
    {
        $all = $this->digests->list($user);
        $own = array_values(array_filter($all, static fn (WeeklyDigest $digest): bool => !$digest->getOrganization() instanceof Organization));
        // The emails of a team one has left have no other page.
        $former = array_values(array_filter($all, static fn (WeeklyDigest $digest): bool => $digest->getOrganization() instanceof Organization && null === $digest->getOrganization()->roleFor($user)));
        $hasStarted = array_any($own, static fn (WeeklyDigest $digest): bool => $digest->isReadable());

        return [
            'items' => array_map(DigestHandler::output(...), $own),
            'former' => array_map(DigestHandler::output(...), $former),
            'nextRunAt' => $this->nextRunAt($user),
            'setup' => $hasStarted || $user->isProcessingRestricted() ? null : $this->setup($user, $own),
        ];
    }

    /** @return array{items: list<array<string, mixed>>, nextRunAt: ?string} */
    public function team(User $user, Organization $team): array
    {
        $items = array_filter($this->digests->list($user), static fn (WeeklyDigest $digest): bool => $digest->getOrganization() === $team);

        return ['items' => array_values(array_map(DigestHandler::output(...), $items)), 'nextRunAt' => $this->nextRunAt($user)];
    }

    /** Null for someone who gets no email. */
    private function nextRunAt(User $user): ?string
    {
        return $this->consent->allowsDigest($user) ? $this->period->cutoff(new DateTimeImmutable())->modify('+1 week')->format(DATE_ATOM) : null;
    }

    /**
     * The steps that lead to a first email.
     *
     * @param list<WeeklyDigest> $digests
     *
     * @return array{isAiReady: bool, sources: string, isMailOn: bool, digest: ?array<string, mixed>, canRequest: bool, blocker: ?string}
     */
    private function setup(User $user, array $digests): array
    {
        $digest = array_find($digests, static fn (WeeklyDigest $digest): bool => $digest->isInProgress()) ?? $digests[0] ?? null;
        $canRequest = $this->firstDigest->allows($user);
        $sources = $this->sourceStep($user);
        $isMailOn = $this->consent->allowsDigest($user);

        return [
            'isAiReady' => $this->intelligence->configured(),
            'sources' => $sources,
            'isMailOn' => $isMailOn,
            'digest' => $digest instanceof WeeklyDigest ? DigestHandler::output($digest) : null,
            'canRequest' => $canRequest,
            'blocker' => $canRequest ? null : $this->blocker($sources, $isMailOn),
        ];
    }

    private function sourceStep(User $user): string
    {
        $states = array_map(static fn (Feed $feed): string => $feed->getReadingState(), $this->sources->selected($user));

        return match (true) {
            [] === $states => 'todo',
            in_array(Feed::READ, $states, true) => 'done',
            in_array(Feed::SEARCHING, $states, true) => 'waiting',
            default => 'problem',
        };
    }

    private function blocker(string $sources, bool $isMailOn): string
    {
        return match (true) {
            'todo' === $sources => 'source',
            'problem' === $sources => 'readable_source',
            !$isMailOn => 'consent',
            'waiting' === $sources => 'reading',
            default => 'soon',
        };
    }
}
