<?php

declare(strict_types=1);

namespace App\Domain\Privacy\Service;

use App\Domain\Auth\Service\AccountEmailFactory;
use App\Domain\Privacy\Handler\PrivacyHandler;
use App\Entity\OrganizationMember;
use App\Entity\Subscription;
use App\Entity\User;

use function count;

use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;

/** Erases the accounts that nobody uses any more, after an email that lets their owner keep them. */
final readonly class InactiveAccounts
{
    private const string ERASED_AFTER = '-2 years';

    private const string WARNED_AFTER = '-23 months';

    /** An account is never erased sooner after its warning, even when the job did not run for a while. */
    private const int DAYS_TO_ANSWER = 30;

    private const int MAX_PER_RUN = 100;

    private const array TEXTS = [
        'en' => [
            'subject' => 'Your Signalist account will be deleted',
            'title' => 'Do you still use Signalist?',
            'intro' => 'You haven’t opened Signalist for almost two years. If you only read the weekly emails, we can’t see it.',
            'button' => 'Keep my account',
            'expiry' => 'To keep your account, log in within 30 days.',
            'ignore' => 'Otherwise your account, your sites and your emails will be deleted.',
        ],
        'fr' => [
            'subject' => 'Ton compte Signalist va être supprimé',
            'title' => 'Tu utilises encore Signalist ?',
            'intro' => 'Tu n’as pas ouvert Signalist depuis presque deux ans. Si tu lis seulement les mails de la semaine, on ne peut pas le voir.',
            'button' => 'Garder mon compte',
            'expiry' => 'Pour garder ton compte, connecte-toi dans les 30 jours.',
            'ignore' => 'Sinon, ton compte, tes sites et tes mails seront supprimés.',
        ],
    ];

    public function __construct(private EntityManagerInterface $em, private PrivacyHandler $privacy, private AccountEmailFactory $emails, private MailerInterface $mailer, private LoggerInterface $logger, private string $frontendUrl)
    {
    }

    /** @return array{warned: int, erased: int} what was done, or what is due when nothing is applied */
    public function run(bool $apply = false): array
    {
        $now = new DateTimeImmutable();
        $unusedSince = $now->modify(self::ERASED_AFTER);
        $warnedBefore = $now->modify('-'.self::DAYS_TO_ANSWER.' days');
        $toErase = $this->unused($unusedSince, $warnedBefore);
        $toWarn = $this->unused($now->modify(self::WARNED_AFTER), null);

        if ($apply) {
            $toErase = array_filter($toErase, fn (User $user): bool => $this->erase($user, $unusedSince, $warnedBefore));
            $toWarn = array_filter($toWarn, fn (User $user): bool => $this->warn($user, $now));
        }

        return ['warned' => count($toWarn), 'erased' => count($toErase)];
    }

    /** The owner may have come back since the list was made: look again, and hold their next visit until this is over. */
    private function erase(User $user, DateTimeImmutable $unusedSince, DateTimeImmutable $warnedBefore): bool
    {
        return $this->em->wrapInTransaction(function () use ($user, $unusedSince, $warnedBefore): bool {
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $warnedAt = $user->getInactivityWarnedAt();

            if ($user->getLastActiveAt() >= $unusedSince || !$warnedAt instanceof DateTimeImmutable || $warnedAt >= $warnedBefore) {
                return false;
            }
            $this->privacy->erase($user);

            return true;
        });
    }

    private function warn(User $user, DateTimeImmutable $now): bool
    {
        try {
            $this->mailer->send($this->emails->create($user, self::TEXTS, rtrim($this->frontendUrl, '/').'/login'));
        } catch (TransportExceptionInterface $exception) {
            // Without its warning, the account stays. The next run tries again.
            $this->logger->warning('Inactivity warning not sent', ['error' => $exception::class]);

            return false;
        }
        $this->em->createQuery('UPDATE '.User::class.' u SET u.inactivityWarnedAt = :now WHERE u = :user')->setParameter('now', $now)->setParameter('user', $user)->execute();

        return true;
    }

    /**
     * Leaves out those who pay, alone or for a team, and the last administrator of a team that others use.
     *
     * @param ?DateTimeImmutable $warnedBefore null for accounts not warned yet
     *
     * @return list<User>
     */
    private function unused(DateTimeImmutable $since, ?DateTimeImmutable $warnedBefore): array
    {
        $member = OrganizationMember::class;
        $query = $this->em->createQuery('SELECT u FROM '.User::class.' u WHERE u.deletedAt IS NULL AND u.emailVerifiedAt IS NOT NULL AND u.lastActiveAt < :since'
            .' AND '.($warnedBefore instanceof DateTimeImmutable ? 'u.inactivityWarnedAt < :warnedBefore' : 'u.inactivityWarnedAt IS NULL')
            .' AND NOT EXISTS (SELECT s.id FROM '.Subscription::class.' s WHERE s.status IN (:open) AND (s.owner = u OR EXISTS (SELECT p.id FROM '.$member.' p WHERE p.organization = s.organization AND p.user = u AND p.role = :admin)))'
            .' AND NOT EXISTS (SELECT m.id FROM '.$member.' m WHERE m.user = u AND m.role = :admin'
            .' AND EXISTS (SELECT o.id FROM '.$member.' o WHERE o.organization = m.organization AND o.user != u)'
            .' AND NOT EXISTS (SELECT a.id FROM '.$member.' a WHERE a.organization = m.organization AND a.user != u AND a.role = :admin))'
            .' ORDER BY u.lastActiveAt')
            ->setParameter('since', $since)->setParameter('admin', 'admin')->setParameter('open', Subscription::OPEN_STATUSES)->setMaxResults(self::MAX_PER_RUN);

        if ($warnedBefore instanceof DateTimeImmutable) {
            $query->setParameter('warnedBefore', $warnedBefore);
        }
        /** @var list<User> $users */
        $users = $query->getResult();

        return $users;
    }
}
