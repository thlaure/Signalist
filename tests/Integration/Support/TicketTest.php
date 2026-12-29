<?php

declare(strict_types=1);

namespace App\Tests\Integration\Support;

use App\Domain\AI\Service\ArticleAnonymizer;
use App\Domain\Privacy\Handler\PrivacyHandler;
use App\Domain\Support\DTO\OpenIssue;
use App\Domain\Support\DTO\TicketInput;
use App\Domain\Support\Handler\TicketHandler;
use App\Domain\Support\Message\SyncTicketsMessage;
use App\Domain\Support\MessageHandler\SyncTicketsMessageHandler;
use App\Domain\Support\Port\IssueTrackerInterface;
use App\Entity\Ticket;
use App\Entity\TicketVote;
use App\Entity\User;
use App\Infrastructure\Async\JobLock;
use App\Tests\Integration\DatabaseTestCase;

use function count;

use DateTimeImmutable;

use const PASSWORD_BCRYPT;

use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class TicketTest extends DatabaseTestCase
{
    /** @var list<OpenIssue> what GitHub has */
    private array $github = [];

    /** @var list<array{string, string, string}> what GitHub was asked to create */
    private array $created = [];

    private bool $isComplete = true;

    private bool $isConfigured = true;

    private bool $losesAnswer = false;

    private User $user;

    private User $other;

    private TicketHandler $tickets;

    private SyncTicketsMessageHandler $worker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->user('lea@example.test', 'Léa Martin');
        $this->other = $this->user('max@example.test', 'Max');
        $tracker = $this->createStub(IssueTrackerInterface::class);
        $tracker->method('configured')->willReturnCallback(fn (): bool => $this->isConfigured);
        $tracker->method('open')->willReturnCallback(fn (): array => ['issues' => $this->github, 'isComplete' => $this->isComplete]);
        $tracker->method('create')->willReturnCallback(function (string $kind, string $title, string $body): array {
            $this->created[] = [$kind, $title, $body];
            $number = 100 + count($this->created);
            $this->github[] = new OpenIssue($number, $title, 'https://github.example/'.$number, $kind, new DateTimeImmutable('+1 second'), true);

            if ($this->losesAnswer) {
                throw new RuntimeException('Connection lost.');
            }

            return [$number, 'https://github.example/'.$number];
        });
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));
        $this->tickets = new TicketHandler($this->entityManager, $tracker, $bus, new ArticleAnonymizer());
        $this->worker = new SyncTicketsMessageHandler($this->entityManager, $tracker, self::getContainer()->get(JobLock::class));
    }

    public function testATicketGoesToGitHubWithoutItsAuthor(): void
    {
        $this->tickets->create($this->user, new TicketInput('bug', " Le mail\narrive deux fois ", 'Je suis Léa Martin, écris à lea@example.test'));
        $this->assertSame([], $this->tickets->list($this->other));
        $this->assertNull($this->tickets->list($this->user)[0]['url']);

        $this->sync();
        $this->assertSame([['bug', 'Le mail arrive deux fois', 'Je suis [PERSON], écris à [EMAIL]']], $this->created);
        $listed = $this->tickets->list($this->other)[0];
        $this->assertSame(['https://github.example/101', 1, false], [$listed['url'], $listed['votes'], $listed['hasVoted']]);
        $this->assertSame('', $this->ticket()->getBody());

        $this->sync();
        $this->assertCount(1, $this->created);
        $this->assertSame(1, $this->entityManager->getRepository(Ticket::class)->count([]));
    }

    public function testALostAnswerDoesNotCreateTheIssueTwice(): void
    {
        $this->tickets->create($this->user, new TicketInput('idea', 'Un mode sombre', 'Pour le soir'));
        $this->losesAnswer = true;

        try {
            $this->sync();
            $this->fail('The failure must reach Messenger, which tries again.');
        } catch (RuntimeException) {
        }
        $this->losesAnswer = false;
        $this->sync();
        $this->assertCount(1, $this->created);
        $this->assertSame(101, $this->ticket()->getNumber());
    }

    public function testIssuesOpenedOnGitHubAreListedAndMostWantedComeFirst(): void
    {
        $this->github = [$this->issue(1, 'Un'), $this->issue(2, 'Deux')];
        $this->sync();
        $second = $this->id('Deux');
        $this->tickets->vote($this->user, $second);
        $this->tickets->vote($this->user, $second);
        $this->tickets->vote($this->other, $second);
        $this->assertSame([['Deux', 2, true], ['Un', 0, false]], $this->seen());

        $this->tickets->unvote($this->user, $second);
        $this->assertSame([['Deux', 1, false], ['Un', 0, false]], $this->seen());
    }

    public function testAnIssueClosedOnGitHubLeavesTheListAndComesBackWithItsVotes(): void
    {
        $this->github = [$this->issue(1, 'Un')];
        $this->sync();
        $this->tickets->vote($this->user, $this->id('Un'));
        $this->github = [];
        $this->sync();
        $this->assertCount(1, $this->seen(), 'The list of GitHub can be late on a new issue.');

        $this->entityManager->getConnection()->executeStatement("UPDATE ticket SET published_at = NOW() - INTERVAL '1 day'");
        $this->entityManager->clear();
        $this->isComplete = false;
        $this->sync();
        $this->assertCount(1, $this->seen(), 'An issue missing from a cut list is not closed.');

        $this->isComplete = true;
        $this->sync();
        $this->assertSame([], $this->tickets->list($this->entityManager->getReference(User::class, $this->user->getId()) ?? $this->user));

        $this->github = [$this->issue(1, 'Un, renommé')];
        $this->sync();
        $this->assertSame([['Un, renommé', 1, true]], $this->seen());
    }

    public function testSimilarTicketsAreFoundWhateverTheAccentsAndThePlurals(): void
    {
        $this->github = [$this->issue(1, 'Les résumés arrivent en double'), $this->issue(2, 'Un mode sombre'), $this->issue(3, 'Le résumé est vide')];
        $this->sync();

        $this->assertSame(['Les résumés arrivent en double', 'Le résumé est vide'], array_column($this->tickets->similar($this->user, 'Resume en double'), 'title'));
        $this->assertSame([], $this->tickets->similar($this->user, 'les un en'), 'Short words are in every title.');
    }

    public function testNobodyVotesForATicketTheyCannotSee(): void
    {
        $this->tickets->create($this->user, new TicketInput('idea', 'Un mode sombre', 'Pour le soir'));
        $this->expectException(NotFoundHttpException::class);
        $this->tickets->vote($this->other, $this->ticket()->getId()->toRfc4122());
    }

    public function testWithoutGitHubNothingIsKept(): void
    {
        $this->isConfigured = false;

        try {
            $this->tickets->create($this->user, new TicketInput('idea', 'Un mode sombre', 'Pour le soir'));
            $this->fail('Tickets need GitHub.');
        } catch (ServiceUnavailableHttpException) {
            $this->assertSame(0, $this->entityManager->getRepository(Ticket::class)->count([]));
        }
    }

    public function testDeletingAnAccountErasesItsVotesAndItsName(): void
    {
        $this->tickets->create($this->user, new TicketInput('idea', 'Publié', 'x'));
        $this->sync();
        $this->tickets->create($this->user, new TicketInput('idea', 'Pas encore envoyé', 'y'));
        $privacy = self::getContainer()->get(PrivacyHandler::class);
        $export = $privacy->export($this->user);
        $this->assertIsArray($export['tickets']);
        $this->assertIsArray($export['votes']);
        $this->assertCount(2, $export['tickets']);
        $this->assertCount(2, $export['votes']);

        $this->user->setPassword(password_hash('motdepasse1', PASSWORD_BCRYPT, ['cost' => 4]));
        $privacy->delete($this->user, 'motdepasse1');
        $this->entityManager->clear();
        $this->assertSame('Publié', $this->ticket()->getTitle());
        $this->assertNull($this->ticket()->getAuthor());
        $this->assertSame(0, $this->entityManager->getRepository(TicketVote::class)->count([]));
    }

    private function sync(): void
    {
        ($this->worker)(new SyncTicketsMessage());
    }

    private function issue(int $number, string $title): OpenIssue
    {
        return new OpenIssue($number, $title, 'https://github.example/'.$number, 'idea', new DateTimeImmutable());
    }

    private function ticket(): Ticket
    {
        $tickets = $this->entityManager->getRepository(Ticket::class)->findAll();
        $this->assertCount(1, $tickets);

        return $tickets[0];
    }

    private function id(string $title): string
    {
        $ticket = $this->entityManager->getRepository(Ticket::class)->findOneBy(['title' => $title]);
        $this->assertInstanceOf(Ticket::class, $ticket);

        return $ticket->getId()->toRfc4122();
    }

    /** @return list<array{mixed, mixed, mixed}> */
    private function seen(): array
    {
        return array_map(static fn (array $ticket): array => [$ticket['title'], $ticket['votes'], $ticket['hasVoted']], $this->tickets->list($this->entityManager->getReference(User::class, $this->user->getId()) ?? $this->user));
    }

    private function user(string $email, string $name): User
    {
        $user = new User()->setEmail($email)->setPassword('hash')->setDisplayName($name)->setEmailVerifiedAt(new DateTimeImmutable());
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
