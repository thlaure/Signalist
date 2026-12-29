<?php

declare(strict_types=1);

namespace App\Domain\Digest\Service;

use App\Domain\AI\Service\ArticleAnonymizer;
use App\Domain\Digest\DTO\Reader;
use App\Domain\Digest\DTO\SelectedArticle;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Entity\Organization;
use App\Entity\OrganizationMember;
use App\Entity\User;
use App\Entity\WeeklyDigest;

use function array_slice;
use function count;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/** Gathers what a person, or a team, said about what they want to read: their goal and their opinions on past articles. */
final readonly class ReaderFinder
{
    /** Interests change. */
    private const string OLDEST_OPINION = '-6 months';

    private const int MAX_EXAMPLES = 8;

    private const int MAX_TITLE = 150;

    /** Opinions it takes for a source to go half of the way to the top or to the bottom. */
    private const int CAUTION = 4;

    public function __construct(private EntityManagerInterface $em, private ArticleAnonymizer $anonymizer, private ConsentPolicy $consent)
    {
    }

    /** @param list<SelectedArticle> $candidates */
    public function find(WeeklyDigest $digest, array $candidates): Reader
    {
        $names = $digest->getReaderNames();
        $votes = [];
        $titles = [];
        $sources = [];
        foreach ($this->rated($digest) as $edition) {
            foreach ($edition->getItems() as $item) {
                $isUseful = $edition->isUseful($item['url']);

                if (null === $isUseful) {
                    continue;
                }
                // In a team, the opinions of the members add up.
                $votes[$item['url']] = ($votes[$item['url']] ?? 0) + ($isUseful ? 1 : -1);
                $titles[$item['url']] ??= $item['title'];
                $sources[$item['source']][] = $isUseful ? 1 : -1;
            }
        }
        $examples = fn (int $sign): array => array_values(array_map(
            fn (string $url): string => mb_substr($this->anonymizer->anonymize($titles[$url], $names), 0, self::MAX_TITLE),
            array_slice(array_keys(array_filter($votes, static fn (int $sum): bool => $sum * $sign > 0)), 0, self::MAX_EXAMPLES),
        ));

        return new Reader(
            sources: array_values(array_unique(array_map(static fn (SelectedArticle $article): string => $article->promptSource, $candidates))),
            goal: $this->anonymizer->anonymize($digest->getScope()->getReadingGoal() ?? '', $names),
            liked: $examples(1),
            disliked: $examples(-1),
            sourceOpinions: array_map(static fn (array $opinions): float => array_sum($opinions) / (count($opinions) + self::CAUTION), $sources),
        );
    }

    /** @return list<WeeklyDigest> newest first. A team and its members each have their own. */
    private function rated(WeeklyDigest $digest): array
    {
        $team = $digest->getOrganization();
        // Opinions reach the AI: only those of the present members who agree to it count.
        $readers = $team instanceof Organization
            ? $team->getMembers()->map(static fn (OrganizationMember $member): User => $member->getUser())->filter(fn (User $user): bool => $this->consent->allows($user, 'external_ai'))->toArray()
            : [$digest->getOwner()];
        $query = $this->em->createQuery('SELECT d FROM '.WeeklyDigest::class.' d WHERE d.owner IN (:readers) AND '.($team instanceof Organization ? 'd.organization = :team' : 'd.organization IS NULL').' AND d.period >= :oldest ORDER BY d.period DESC, d.id DESC')
            ->setParameter('readers', array_map(static fn (User $user): string => $user->getId()->toRfc4122(), array_values($readers)))
            ->setParameter('oldest', new DateTimeImmutable(self::OLDEST_OPINION)->format('Y-m-d'));

        if ($team instanceof Organization) {
            $query->setParameter('team', $team);
        }
        /** @var list<WeeklyDigest> $editions */
        $editions = $query->getResult();

        return $editions;
    }
}
