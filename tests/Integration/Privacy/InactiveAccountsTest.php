<?php

declare(strict_types=1);

namespace App\Tests\Integration\Privacy;

use App\Domain\Auth\Service\AccountEmailFactory;
use App\Domain\Privacy\Handler\PrivacyHandler;
use App\Domain\Privacy\Service\AccountActivity;
use App\Domain\Privacy\Service\InactiveAccounts;
use App\Entity\Organization;
use App\Entity\OrganizationMember;
use App\Entity\Subscription;
use App\Entity\User;
use App\Tests\Integration\DatabaseTestCase;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Events;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class InactiveAccountsTest extends DatabaseTestCase
{
    /** @var list<Email> */
    private array $sent = [];

    public function testAnUnusedAccountIsWarnedThenErased(): void
    {
        $this->user('active', '-22 months');
        $forgotten = $this->user('forgotten', '-3 years')->setLocale('fr');
        $this->entityManager->flush();

        $this->assertSame(['warned' => 1, 'erased' => 0], $this->accounts()->run());
        $this->assertSame([], $this->sent, 'Nothing happens without --apply.');

        $this->assertSame(['warned' => 1, 'erased' => 0], $this->accounts()->run(true));
        $this->assertCount(1, $this->sent);
        $this->assertSame('forgotten@example.test', $this->sent[0]->getTo()[0]->getAddress());
        $this->assertSame('Ton compte Signalist va être supprimé', $this->sent[0]->getSubject());
        $this->assertStringContainsString('/login', (string) $this->sent[0]->getTextBody());

        $this->warnedSince('-29 days');
        $this->assertSame(['warned' => 0, 'erased' => 0], $this->accounts()->run(true), 'There is still time to answer.');

        $this->warnedSince('-31 days');
        $this->assertSame(['warned' => 0, 'erased' => 1], $this->accounts()->run(true));
        $this->entityManager->refresh($forgotten);
        $this->assertTrue($forgotten->isDeleted());
        $this->assertStringStartsWith('deleted-', $forgotten->getEmail());
        $this->assertSame(['warned' => 0, 'erased' => 0], $this->accounts()->run(true));
    }

    public function testComingBackKeepsTheAccount(): void
    {
        $user = $this->user('back', '-3 years');
        $this->accounts()->run(true);
        $this->warnedSince('-31 days');
        $this->entityManager->refresh($user);

        self::getContainer()->get(AccountActivity::class)->record($user);

        $this->entityManager->refresh($user);
        $this->assertNull($user->getInactivityWarnedAt());
        $this->assertSame(['warned' => 0, 'erased' => 0], $this->accounts()->run(true));
    }

    public function testComingBackDuringTheRunKeepsTheAccount(): void
    {
        $this->user('late', '-3 years');
        $this->accounts()->run(true);
        $this->warnedSince('-31 days');
        $connection = $this->entityManager->getConnection();
        // Its owner logs in once the list is made, just before the account is looked at again.
        $this->entityManager->getEventManager()->addEventListener([Events::postLoad], new readonly class($connection) {
            public function __construct(private Connection $connection)
            {
            }

            public function postLoad(): void
            {
                $this->connection->executeStatement('UPDATE "user" SET last_active_at = NOW(), inactivity_warned_at = NULL');
            }
        });
        $this->entityManager->clear();

        $this->assertSame(['warned' => 0, 'erased' => 0], $this->accounts()->run(true));
        $this->assertSame(0, $connection->fetchOne('SELECT COUNT(*) FROM "user" WHERE deleted_at IS NOT NULL'));
    }

    public function testAnAccountIsNotErasedBeforeTwoYears(): void
    {
        $this->user('almost', '-23 months -1 day');
        $this->assertSame(1, $this->accounts()->run(true)['warned']);
        $this->warnedSince('-31 days');
        $this->assertSame(0, $this->accounts()->run(true)['erased']);
    }

    public function testThoseWhoPayOrHoldATeamAreKept(): void
    {
        $payer = $this->user('payer', '-3 years');
        $this->entityManager->persist($this->paid(new Subscription($payer)));
        $treasurer = $this->user('treasurer', '-3 years');
        $paidTeam = $this->team($treasurer);
        $this->entityManager->persist($this->paid(new Subscription(organization: $paidTeam)));
        $colleague = $this->user('colleague', '-1 day');
        $this->team($this->user('last-admin', '-3 years'), $colleague);
        $alone = $this->user('alone', '-3 years');
        $this->team($alone);
        $this->entityManager->flush();

        $this->accounts()->run(true);
        $this->assertSame(['alone@example.test'], array_map(static fn (Email $email): string => $email->getTo()[0]->getAddress(), $this->sent));
    }

    public function testAWarningThatDidNotLeaveIsSentAgain(): void
    {
        $this->user('unlucky', '-3 years');
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('Down'));
        $this->assertSame(0, $this->accounts($mailer)->run(true)['warned']);
        $this->assertSame(1, $this->accounts()->run(true)['warned']);
    }

    private function user(string $name, string $lastActive): User
    {
        $user = new User()->setEmail($name.'@example.test')->setPassword('hash')->setEmailVerifiedAt(new DateTimeImmutable());
        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->entityManager->getConnection()->executeStatement('UPDATE "user" SET last_active_at = :at WHERE id = :id', ['at' => new DateTimeImmutable($lastActive)->format('Y-m-d H:i:s'), 'id' => $user->getId()->toRfc4122()]);

        return $user;
    }

    private function team(User $administrator, User ...$others): Organization
    {
        $team = new Organization('Team');
        $this->entityManager->persist($team);
        $this->entityManager->persist(new OrganizationMember($team, $administrator, 'admin'));
        foreach ($others as $other) {
            $this->entityManager->persist(new OrganizationMember($team, $other, 'reader'));
        }

        return $team;
    }

    private function paid(Subscription $subscription): Subscription
    {
        $subscription->apply('active', 'premium', new DateTimeImmutable('+1 month'));

        return $subscription;
    }

    private function warnedSince(string $when): void
    {
        $this->entityManager->getConnection()->executeStatement('UPDATE "user" SET inactivity_warned_at = :at WHERE inactivity_warned_at IS NOT NULL', ['at' => new DateTimeImmutable($when)->format('Y-m-d H:i:s')]);
    }

    private function accounts(?MailerInterface $mailer = null): InactiveAccounts
    {
        if (!$mailer instanceof MailerInterface) {
            $mailer = $this->createStub(MailerInterface::class);
            $mailer->method('send')->willReturnCallback(function (RawMessage $message): void {
                $this->assertInstanceOf(Email::class, $message);
                $this->sent[] = $message;
            });
        }

        return new InactiveAccounts($this->entityManager, self::getContainer()->get(PrivacyHandler::class), new AccountEmailFactory('noreply@example.test'), $mailer, new NullLogger(), 'https://app.example.test');
    }
}
