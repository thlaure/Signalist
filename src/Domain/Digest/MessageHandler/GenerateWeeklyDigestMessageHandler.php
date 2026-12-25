<?php

declare(strict_types=1);

namespace App\Domain\Digest\MessageHandler;

use App\Domain\Digest\DTO\SelectedArticle;
use App\Domain\Digest\Message\GenerateWeeklyDigestMessage;
use App\Domain\Digest\Port\DigestIntelligenceInterface;
use App\Domain\Digest\Service\ArticleSelector;
use App\Domain\Digest\Service\DigestEmailFactory;
use App\Domain\Digest\Service\DigestLimits;
use App\Domain\Digest\Service\SourcePolicy;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Entity\Feed;
use App\Entity\User;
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

            if ('ready' !== $digest->getStatus() && !$this->generate($digest)) {
                return;
            }
            $this->send($digest);
        });
    }

    /** @return bool true when the summaries are saved and the email can be sent */
    private function generate(WeeklyDigest $digest): bool
    {
        $owner = $digest->getOwner();

        if (!$this->allowed($owner)) {
            return $this->stop($digest, 'cancelled');
        }

        if ($this->sources->needsSelection($owner)) {
            return $this->stop($digest, 'selection_required');
        }
        $articles = $this->selector->select($digest);

        if ([] === $articles) {
            return $this->stop($digest, 'empty');
        }

        if (!$this->ai->configured()) {
            return $this->stop($digest, 'setup_pending');
        }

        if ($digest->getAttempts() >= $this->limits->attemptsPerDigest) {
            return $this->stop($digest, 'failed');
        }
        $digest->attempt();
        $this->em->flush();

        try {
            $items = $this->summarize($articles, $owner->getLocale());
        } catch (Throwable $exception) {
            // No rethrow: Messenger retries would burn the attempt budget within seconds.
            // The weekly dispatcher re-queues the digest once its dispatch lease expires.
            $this->logger?->warning('Weekly digest generation failed', ['digestId' => $digest->getId()->toRfc4122(), 'attempts' => $digest->getAttempts(), 'error' => $exception::class]);

            return $this->stop($digest, $digest->getAttempts() >= $this->limits->attemptsPerDigest ? 'failed' : 'queued');
        }

        if (!$this->allowed($owner)) {
            return $this->stop($digest, 'cancelled');
        }
        $this->complete($digest, $items, $articles);

        return true;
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
        $input = array_map(static fn (SelectedArticle $article): array => ['title' => $article->promptTitle, 'text' => $article->promptText], $articles);
        $summaries = $this->ai->summarize($input, $locale);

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
     */
    private function complete(WeeklyDigest $digest, array $items, array $articles): void
    {
        $this->em->wrapInTransaction(function () use ($digest, $items, $articles): void {
            $digest->complete($items);
            // A bulk update, because a source can be deleted while the summaries are being written.
            $this->em->createQuery('UPDATE '.Feed::class.' f SET f.lastDigestAt = :now WHERE f.id IN (:ids)')
                ->setParameter('now', new DateTimeImmutable())
                ->setParameter('ids', array_map(static fn (SelectedArticle $article): string => $article->feedId->toRfc4122(), $articles))
                ->execute();
        });
    }

    private function send(WeeklyDigest $digest): void
    {
        if (!$this->allowed($digest->getOwner())) {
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

    /** @phpstan-impure Consent can change while inference runs. */
    private function allowed(User $owner): bool
    {
        $this->em->refresh($owner);

        return $owner->isEmailVerified() && $this->consent->allows($owner, 'newsletter') && $this->consent->allows($owner, 'external_ai');
    }
}
