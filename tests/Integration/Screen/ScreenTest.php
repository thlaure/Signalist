<?php

declare(strict_types=1);

namespace App\Tests\Integration\Screen;

use App\Domain\Organization\Handler\OrganizationHandler;
use App\Domain\Privacy\Exception\ConsentRequiredException;
use App\Domain\Privacy\Handler\PrivacyHandler;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Domain\Screen\Handler\ScreenHandler;
use App\Domain\Screen\Message\DrawScreenMessage;
use App\Domain\Screen\MessageHandler\DrawScreenMessageHandler;
use App\Domain\Screen\Port\ScreenWriterInterface;
use App\Entity\Organization;
use App\Entity\OrganizationMember;
use App\Entity\Screen;
use App\Entity\User;
use App\Entity\UserConsent;
use App\Infrastructure\Async\JobLock;
use App\Tests\Integration\DatabaseTestCase;
use DateTimeImmutable;

use const PASSWORD_BCRYPT;

use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class ScreenTest extends DatabaseTestCase
{
    private User $reader;

    private ScreenHandler $screens;

    private DrawScreenMessageHandler $worker;

    /** What the AI answers. Null when it is down. */
    private ?string $code = 'return 1;';

    /** @var list<array{string, ?string, mixed}> what the AI was asked */
    private array $asked = [];

    /** @var list<string> */
    private array $queue = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->reader = $this->user('reader@example.test');
        $writer = $this->createStub(ScreenWriterInterface::class);
        $writer->method('configured')->willReturn(true);
        $writer->method('write')->willReturnCallback(function (string $request, ?string $base, string $locale, ?array $broken = null): string {
            /* @var array{code: string, error: string}|null $broken */
            $this->asked[] = [$request, $base, $broken];

            return $this->code ?? throw new RuntimeException('down');
        });
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            if ($message instanceof DrawScreenMessage) {
                $this->queue[] = $message->screenId;
            }

            return new Envelope($message);
        });
        $consent = self::getContainer()->get(ConsentPolicy::class);
        $this->screens = new ScreenHandler($this->entityManager, $consent, $writer, $bus);
        $this->worker = new DrawScreenMessageHandler($this->entityManager, self::getContainer()->get(JobLock::class), $consent, $writer);
    }

    public function testATrialChangesNothingUntilItIsKept(): void
    {
        $this->ask('Range  par site');
        $this->assertNull($this->screens->show($this->reader)['screen']);
        $this->assertSame(['trial', ['Range par site'], 'return 1;'], $this->trial());

        $this->screens->keep($this->reader);
        $shown = $this->screens->show($this->reader);
        $this->assertNull($shown['trial']);
        $this->assertSame('return 1;', $shown['screen']['code'] ?? null);

        $this->screens->restoreOriginal($this->reader);
        $this->assertNull($this->screens->show($this->reader)['screen']);
    }

    public function testEachRequestBuildsOnWhatTheUserSees(): void
    {
        $this->ask('un');
        $this->code = 'return 2;';
        $this->ask('deux');
        $this->screens->keep($this->reader);
        $this->ask('trois');
        $this->screens->discard($this->reader);
        $this->ask('quatre');

        $this->assertSame([['un', null, null], ['deux', 'return 1;', null], ['trois', 'return 2;', null], ['quatre', 'return 2;', null]], $this->asked);
        $this->assertSame(['un', 'deux', 'quatre'], $this->trial()[1]);
        $this->assertSame(2, $this->entityManager->getRepository(Screen::class)->count([]));
    }

    public function testAFailedRequestLosesNothing(): void
    {
        $this->ask('un');
        $this->code = null;
        $this->ask('deux');
        $this->assertSame(['failed', ['un', 'deux'], 'return 1;'], $this->trial());

        $this->ask('trois');
        $this->assertSame(['trois', 'return 1;', null], $this->asked[2]);
        $this->assertSame(['un', 'trois'], $this->trial()[1]);

        $this->screens->discard($this->reader);
        $this->assertSame(['trial', ['un'], 'return 1;'], $this->trial());
        $this->screens->discard($this->reader);
        $this->assertNull($this->screens->show($this->reader)['trial']);
    }

    public function testKeepingTwiceKeepsOnce(): void
    {
        $this->ask('un');
        $this->screens->keep($this->reader);

        try {
            $this->screens->keep($this->reader);
            $this->fail('A second keep must be refused.');
        } catch (ConflictHttpException) {
            $this->assertSame(1, $this->entityManager->getRepository(Screen::class)->count(['status' => Screen::KEPT]));
        }
    }

    public function testARequestLostOnTheWayDoesNotWaitForever(): void
    {
        $this->screens->ask($this->reader, 'un');
        $this->entityManager->getConnection()->executeStatement("UPDATE screen SET requested_at = NOW() - INTERVAL '6 hours'");
        $this->entityManager->clear();
        $this->assertSame('failed', $this->trial()[0]);
    }

    public function testTheAiIsNotAskedOnceConsentIsWithdrawn(): void
    {
        $this->screens->ask($this->reader, 'un');
        $consent = $this->entityManager->getRepository(UserConsent::class)->findOneBy(['user' => $this->reader]);
        $this->assertInstanceOf(UserConsent::class, $consent);
        $this->entityManager->remove($consent);
        $this->entityManager->flush();
        $this->draw();
        $this->assertSame('failed', $this->trial()[0]);
        $this->assertSame([], $this->asked);
    }

    public function testScreensAreExportedAndErasedExceptTheOneATeamKeeps(): void
    {
        $team = new Organization('Les Devs');
        $this->save($team, new OrganizationMember($team, $this->reader, 'admin'), new OrganizationMember($team, $this->user('colleague@example.test'), 'admin'));
        $this->ask('Pour moi');
        $this->ask('Pour nous', $team);
        $this->screens->keep($this->reader, $team);

        $privacy = self::getContainer()->get(PrivacyHandler::class);
        $exported = $privacy->export($this->reader)['screens'] ?? null;
        $this->assertIsArray($exported);
        $this->assertSame([['Pour moi']], array_column($exported, 'requests'));

        $this->reader->setPassword(password_hash('motdepasse1', PASSWORD_BCRYPT, ['cost' => 4]));
        $privacy->delete($this->reader, 'motdepasse1');
        $this->entityManager->clear();
        $left = $this->entityManager->getRepository(Screen::class)->findAll();
        $this->assertCount(1, $left);
        $this->assertSame(['Pour nous'], $left[0]->getRequests());
    }

    public function testCodeThatDoesNotRunGetsOneCorrection(): void
    {
        $this->ask('un');
        $id = $this->screens->show($this->reader)['trial']['id'] ?? '';
        $this->assertIsString($id);
        $this->screens->reportFailure($this->reader, 'another-trial', 'a is not defined');
        $this->assertSame('trial', $this->trial()[0]);

        $this->screens->reportFailure($this->reader, $id, 'a is not defined');
        $this->assertSame(['pending', ['un'], null], $this->trial());
        $this->draw();
        $this->assertSame(['un', null, ['code' => 'return 1;', 'error' => 'a is not defined']], $this->asked[1]);
        $this->assertSame('trial', $this->trial()[0]);

        $this->screens->reportFailure($this->reader, $id, 'again');
        $this->assertSame('failed', $this->trial()[0]);
        $this->assertSame([], $this->queue);
    }

    public function testABrokenAiEndsTheTrialAndNothingCanBeKept(): void
    {
        $this->code = null;
        $this->ask('un');
        $this->assertSame('failed', $this->trial()[0]);
        $this->expectException(ConflictHttpException::class);
        $this->screens->keep($this->reader);
    }

    public function testTheAiNeedsConsent(): void
    {
        $this->expectException(ConsentRequiredException::class);
        $this->screens->ask($this->user('other@example.test', false), 'un');
    }

    public function testATeamTrialIsPrivateThenTheTeamKeepsItWithoutItsAuthor(): void
    {
        $team = new Organization('Les Devs');
        $colleague = $this->user('colleague@example.test');
        $member = new OrganizationMember($team, $this->reader, 'admin');
        $this->save($team, $member, new OrganizationMember($team, $colleague, 'admin'));
        $this->ask('Pour nous', $team);

        $this->assertNull($this->screens->show($this->reader)['trial']);
        $this->assertSame(['available' => true, 'screen' => null, 'trial' => null], $this->screens->show($colleague, $team));

        $this->screens->keep($this->reader, $team);
        $this->assertNull($this->screens->show($colleague)['screen']);
        $this->assertSame('return 1;', $this->screens->show($colleague, $team)['screen']['code'] ?? null);

        $this->ask('Un essai de plus', $team);
        self::getContainer()->get(OrganizationHandler::class)->leave($this->reader, $team->getId()->toRfc4122());
        $this->assertSame(1, $this->entityManager->getRepository(Screen::class)->count([]));
        $this->assertNotNull($this->screens->show($colleague, $team)['screen']);
    }

    private function ask(string $words, ?Organization $team = null): void
    {
        $this->screens->ask($this->reader, $words, $team);
        $this->draw();
    }

    private function draw(): void
    {
        foreach ($this->queue as $id) {
            ($this->worker)(new DrawScreenMessage($id));
        }
        $this->queue = [];
    }

    /** @return array{mixed, mixed, mixed} */
    private function trial(): array
    {
        $trial = $this->screens->show($this->reader)['trial'];
        $this->assertIsArray($trial);

        return [$trial['status'], $trial['requests'], $trial['code']];
    }

    private function user(string $email, bool $hasConsent = true): User
    {
        $user = new User()->setEmail($email)->setPassword('hash')->setEmailVerifiedAt(new DateTimeImmutable());
        $this->save($user, ...$hasConsent ? [new UserConsent($user, 'external_ai', true)] : []);

        return $user;
    }

    private function save(object ...$entities): void
    {
        foreach ($entities as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
    }
}
