<?php

declare(strict_types=1);

namespace App\Domain\Digest\MessageHandler;

use App\Domain\Digest\DTO\SelectedArticle;
use App\Domain\Digest\Message\GenerateWeeklyDigestMessage;
use App\Domain\Digest\Port\DigestIntelligenceInterface;
use App\Domain\Digest\Service\ArticleSelector;
use App\Domain\Digest\Service\DigestEmailFactory;
use App\Domain\Digest\Service\DigestLimits;
use App\Domain\Digest\Service\ReaderFinder;
use App\Domain\Digest\Service\SourcePolicy;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Entity\Feed;
use App\Entity\Organization;
use App\Entity\OrganizationMember;
use App\Entity\WeeklyDigest;
use App\Infrastructure\Async\JobLock;

use function count;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

use function in_array;

use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;
use Throwable;

#[AsMessageHandler]
final readonly class GenerateWeeklyDigestMessageHandler
{
    public function __construct(
        private EntityManagerInterface $em,
        private JobLock $lock,
        private SourcePolicy $sources,
        private ConsentPolicy $consent,
        private ArticleSelector $selector,
        private ReaderFinder $readers,
        private DigestIntelligenceInterface $ai,
        private DigestLimits $limits,
        private DigestEmailFactory $emails,
        private MailerInterface $mailer,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(GenerateWeeklyDigestMessage $message): void
    {
        $this->lock->run('weekly-digest-'.$message->digestId, function () use ($message): void {
            $digest = $this->em->find(WeeklyDigest::class, Uuid::fromString($message->digestId));

            if (!$digest instanceof WeeklyDigest) {
                return;
            }
            $this->em->refresh($digest);

            if (!in_array($digest->getStatus(), ['queued', 'generating', 'setup_pending', 'ready'], true)) {
                return;
            }

            if ('ready' !== $digest->getStatus() && !$this->prepare($digest)) {
                return;
            }
            $this->send($digest);
        });
    }

    /**
     * Members of a team get the same edition: the first copy is written, the others reuse it.
     * A copy that finds another one being written keeps its status, and the dispatcher brings it back.
     */
    private function prepare(WeeklyDigest $digest): bool
    {
        $team = $digest->getOrganization();

        if (!$team instanceof Organization) {
            return $this->generate($digest);
        }
        $isReady = false;
        $this->lock->run('team-digest-'.$team->getId()->toRfc4122().'-'.$digest->getKind().'-'.$digest->getPeriod(), function () use ($digest, &$isReady): void {
            $isReady = $this->generate($digest);
        });

        return $isReady;
    }

    /** @return bool true when the summaries are saved and the email can be sent */
    private function generate(WeeklyDigest $digest): bool
    {
        if (!$this->allowed($digest)) {
            return $this->stop($digest, 'cancelled');
        }
        $written = $this->writtenCopy($digest);

        if ($written instanceof WeeklyDigest) {
            $digest->complete($written->getItems(), $written->getDiscarded());
            $this->em->flush();

            return true;
        }

        if ($this->sources->needsSelection($digest->getScope())) {
            return $this->stop($digest, 'selection_required');
        }
        $candidates = $this->selector->candidates($digest);

        if ([] === $candidates) {
            return $this->stop($digest, 'empty');
        }

        if (!$this->ai->configured()) {
            return $this->stop($digest, 'setup_pending');
        }

        if ($this->attempts($digest) >= $this->limits->attemptsPerDigest) {
            return $this->stop($digest, 'failed');
        }
        $digest->attempt();
        $this->em->flush();

        try {
            [$articles, $others] = $this->sort($digest, $candidates);
            $items = $this->summarize($articles, $digest->getScope()->getLocale());
        } catch (Throwable $exception) {
            // No rethrow: Messenger retries would burn the attempt budget within seconds.
            // The weekly dispatcher re-queues the digest once its dispatch lease expires.
            $this->logger?->warning('Weekly digest generation failed', ['digestId' => $digest->getId()->toRfc4122(), 'attempts' => $digest->getAttempts(), 'error' => $exception::class]);

            return $this->stop($digest, $this->attempts($digest) >= $this->limits->attemptsPerDigest ? 'failed' : 'queued');
        }

        if (!$this->allowed($digest)) {
            return $this->stop($digest, 'cancelled');
        }
        $this->complete($digest, $items, $articles, $others);

        return true;
    }

    /** What another member of the team already got. */
    private function writtenCopy(WeeklyDigest $digest): ?WeeklyDigest
    {
        return array_find($this->copies($digest), static fn (WeeklyDigest $copy): bool => [] !== $copy->getItems());
    }

    /** Each edition gets a few tries, not each copy of it. */
    private function attempts(WeeklyDigest $digest): int
    {
        return $digest->getOrganization() instanceof Organization
            ? array_sum(array_map(static fn (WeeklyDigest $copy): int => $copy->getAttempts(), $this->copies($digest)))
            : $digest->getAttempts();
    }

    /** @return list<WeeklyDigest> the same edition, for every member of the team */
    private function copies(WeeklyDigest $digest): array
    {
        return $digest->getOrganization() instanceof Organization
            ? $this->em->getRepository(WeeklyDigest::class)->findBy(['organization' => $digest->getOrganization(), 'kind' => $digest->getKind(), 'period' => $digest->getPeriod()])
            : [];
    }

    /**
     * @param list<SelectedArticle> $candidates
     *
     * @return array{list<SelectedArticle>, list<SelectedArticle>} the articles of the email and the others
     */
    private function sort(WeeklyDigest $digest, array $candidates): array
    {
        $reader = $this->readers->find($digest, $candidates);

        return $this->selector->pick($candidates, $this->ai->rate($this->prompts($candidates), $reader), $reader->sourceOpinions);
    }

    /**
     * @param list<SelectedArticle> $articles
     *
     * @return list<array{title: string, text: string}>
     */
    private function prompts(array $articles): array
    {
        return array_map(static fn (SelectedArticle $article): array => ['title' => $article->promptTitle, 'text' => $article->promptText], $articles);
    }

    /**
     * An article without a usable summary keeps its title and link: better a bare link than an invented summary.
     *
     * @param list<SelectedArticle> $articles
     *
     * @return list<array{title: string, url: string, source: string, summary: string}>
     */
    private function summarize(array $articles, string $locale): array
    {
        $summaries = $this->ai->summarize($this->prompts($articles), $locale);

        if (count($summaries) !== count($articles) || [] === array_filter($summaries)) {
            throw new RuntimeException('No usable digest summary.');
        }

        return array_map(static fn (SelectedArticle $article, ?string $summary): array => [
            'title' => $article->title,
            'url' => $article->url,
            'source' => $article->source,
            'summary' => $summary ?? '',
        ], $articles, $summaries);
    }

    /**
     * @param list<array{title: string, url: string, source: string, summary: string}> $items
     * @param list<SelectedArticle> $articles
     * @param list<SelectedArticle> $others
     */
    private function complete(WeeklyDigest $digest, array $items, array $articles, array $others): void
    {
        $this->em->wrapInTransaction(function () use ($digest, $items, $articles, $others): void {
            $digest->complete($items, array_map(static fn (SelectedArticle $article): array => ['title' => $article->title, 'url' => $article->url, 'source' => $article->source], $others));
            // A bulk update, because a source can be deleted while the summaries are being written.
            $this->em->createQuery('UPDATE '.Feed::class.' f SET f.lastDigestAt = :now WHERE f.id IN (:ids)')
                ->setParameter('now', new DateTimeImmutable())
                ->setParameter('ids', array_map(static fn (SelectedArticle $article): string => $article->feedId->toRfc4122(), $articles))
                ->execute();
        });
    }

    private function send(WeeklyDigest $digest): void
    {
        if (!$this->allowed($digest)) {
            $this->stop($digest, 'cancelled');

            return;
        }
        $email = $this->emails->create($digest);
        $digest->setStatus('sending');
        $this->em->flush();

        try {
            $this->mailer->send($email);
            $digest->sent();
            $this->em->flush();
        } catch (Throwable) {
            $this->stop($digest, 'uncertain');

            throw new RuntimeException('Digest delivery is uncertain; automatic resend disabled.');
        }
    }

    private function stop(WeeklyDigest $digest, string $status): false
    {
        $digest->setStatus($status);
        $this->em->flush();

        return false;
    }

    /** @phpstan-impure Consent and membership can change while inference runs. */
    private function allowed(WeeklyDigest $digest): bool
    {
        $owner = $digest->getOwner();
        $this->em->refresh($owner);

        if ($digest->getOrganization() instanceof Organization && 0 === $this->em->getRepository(OrganizationMember::class)->count(['organization' => $digest->getOrganization(), 'user' => $owner])) {
            return false;
        }

        return $owner->isEmailVerified() && $this->consent->allows($owner, 'newsletter') && $this->consent->allows($owner, 'external_ai');
    }
}
