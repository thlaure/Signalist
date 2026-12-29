<?php

declare(strict_types=1);

namespace App\Domain\Support\Handler;

use App\Domain\AI\Service\ArticleAnonymizer;
use App\Domain\Support\DTO\TicketInput;
use App\Domain\Support\Message\SyncTicketsMessage;
use App\Domain\Support\Port\IssueTrackerInterface;
use App\Domain\Support\Service\TitleMatcher;
use App\Entity\Ticket;
use App\Entity\TicketVote;
use App\Entity\User;

use function array_slice;

use Doctrine\ORM\EntityManagerInterface;

use function is_string;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

final readonly class TicketHandler
{
    private const int MAX_SIMILAR = 3;

    public function __construct(private EntityManagerInterface $entityManager, private IssueTrackerInterface $tracker, private MessageBusInterface $bus, private ArticleAnonymizer $anonymizer)
    {
    }

    public function configured(): bool
    {
        return $this->tracker->configured();
    }

    /** @return list<array<string, mixed>> open tickets, most wanted first; one that GitHub does not have yet is only for its author */
    public function list(User $user): array
    {
        /** @var list<array{0: Ticket, votes: int|string, own: int|string}> $rows */
        $rows = $this->entityManager->createQuery(
            'SELECT t, COUNT(v.voter) AS votes, SUM(CASE WHEN v.voter = :user THEN 1 ELSE 0 END) AS own
             FROM '.Ticket::class.' t LEFT JOIN '.TicketVote::class.' v WITH v.ticket = t
             WHERE t.isOpen = true AND (t.number IS NOT NULL OR t.author = :user)
             GROUP BY t ORDER BY votes DESC, t.createdAt DESC',
        )->setParameter('user', $user)->getResult();

        return array_map(static fn (array $row): array => [
            'id' => $row[0]->getId()->toRfc4122(),
            'kind' => $row[0]->getKind(),
            'title' => $row[0]->getTitle(),
            'url' => $row[0]->getUrl(),
            'votes' => (int) $row['votes'],
            'hasVoted' => (int) $row['own'] > 0,
        ], $rows);
    }

    /** @return list<array<string, mixed>> the open tickets that share the most words with a title */
    public function similar(User $user, string $title): array
    {
        $scores = [];
        $tickets = $this->list($user);
        foreach ($tickets as $index => $ticket) {
            $scores[$index] = TitleMatcher::score($title, is_string($ticket['title']) ? $ticket['title'] : '');
        }
        arsort($scores);

        return array_map(static fn (int $index): array => $tickets[$index], array_slice(array_keys(array_filter($scores)), 0, self::MAX_SIMILAR));
    }

    /** Anyone can read an issue: the name and the address of the author never go with it. */
    public function create(User $user, TicketInput $input): void
    {
        if (!$this->configured()) {
            throw new ServiceUnavailableHttpException(null, 'Tickets are not available.');
        }
        $names = mb_strlen($user->getDisplayName()) > 2 ? [$user->getDisplayName()] : [];
        $clean = fn (string $text): string => $this->anonymizer->anonymize(trim($text), $names);
        $ticket = new Ticket($input->kind, $clean((string) preg_replace('/\s+/u', ' ', $input->title)), $clean($input->body), $user);
        $this->entityManager->persist($ticket);
        $this->entityManager->persist(new TicketVote($ticket, $user));
        $this->entityManager->flush();
        $this->bus->dispatch(new SyncTicketsMessage());
    }

    public function vote(User $user, string $id): void
    {
        $ticket = $this->ticket($user, $id);
        // Two clicks at the same time are one vote.
        $this->entityManager->getConnection()->executeStatement(
            'INSERT INTO ticket_vote (ticket_id, voter_id) VALUES (:ticket, :voter) ON CONFLICT DO NOTHING',
            ['ticket' => $ticket->getId()->toRfc4122(), 'voter' => $user->getId()->toRfc4122()],
        );
    }

    public function unvote(User $user, string $id): void
    {
        $this->entityManager->createQuery('DELETE FROM '.TicketVote::class.' v WHERE v.ticket = :ticket AND v.voter = :user')
            ->setParameter('ticket', $this->ticket($user, $id))->setParameter('user', $user)->execute();
    }

    private function ticket(User $user, string $id): Ticket
    {
        $ticket = Uuid::isValid($id) ? $this->entityManager->find(Ticket::class, Uuid::fromString($id)) : null;

        if (!$ticket instanceof Ticket || !$ticket->isOpen() || (null === $ticket->getNumber() && $ticket->getAuthor() !== $user)) {
            throw new NotFoundHttpException();
        }

        return $ticket;
    }
}
