<?php

declare(strict_types=1);

namespace App\Domain\Support\MessageHandler;

use App\Domain\Support\DTO\OpenIssue;
use App\Domain\Support\Message\SyncTicketsMessage;
use App\Domain\Support\Port\IssueTrackerInterface;
use App\Entity\Ticket;
use App\Infrastructure\Async\JobLock;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Sends the new tickets to GitHub and copies its open issues here. Running it twice changes nothing. */
#[AsMessageHandler]
final readonly class SyncTicketsMessageHandler
{
    public function __construct(private EntityManagerInterface $entityManager, private IssueTrackerInterface $tracker, private JobLock $lock)
    {
    }

    public function __invoke(SyncTicketsMessage $message): void
    {
        if ($this->tracker->configured()) {
            $this->lock->run('tickets', $this->sync(...));
        }
    }

    private function sync(): void
    {
        ['issues' => $issues, 'isComplete' => $isComplete] = $this->tracker->open();
        $tickets = [];
        $waiting = [];
        foreach ($this->entityManager->getRepository(Ticket::class)->findBy([], ['createdAt' => 'ASC']) as $ticket) {
            if (null === $ticket->getNumber()) {
                $waiting[] = $ticket;
            } else {
                $tickets[$ticket->getNumber()] = $ticket;
            }
        }
        $unknown = array_filter($issues, static fn (OpenIssue $issue): bool => !isset($tickets[$issue->number]));

        foreach ($waiting as $ticket) {
            // GitHub may have created it just before the connection was lost.
            $key = array_find_key($unknown, static fn (OpenIssue $issue): bool => $issue->isOurs && $issue->title === $ticket->getTitle() && $issue->createdAt >= $ticket->getCreatedAt());

            if (null === $key) {
                $ticket->publish(...$this->tracker->create($ticket->getKind(), $ticket->getTitle(), $ticket->getBody()));
            } else {
                $ticket->publish($unknown[$key]->number, $unknown[$key]->url);
                unset($unknown[$key]);
            }
            $this->entityManager->flush();
        }

        foreach ($unknown as $issue) {
            $ticket = new Ticket($issue->kind, mb_substr($issue->title, 0, 255));
            $ticket->publish($issue->number, $issue->url);
            $this->entityManager->persist($ticket);
        }
        $open = [];
        foreach ($issues as $issue) {
            $open[] = $issue->number;
            ($tickets[$issue->number] ?? null)?->follow($issue->kind, $issue->title);
        }

        if ($isComplete) {
            // The list of GitHub can be a little late on a new issue.
            $recent = new DateTimeImmutable('-10 minutes');
            foreach (array_diff_key($tickets, array_flip($open)) as $ticket) {
                if ($ticket->getPublishedAt() < $recent) {
                    $ticket->close();
                }
            }
        }
        $this->entityManager->flush();
    }
}
