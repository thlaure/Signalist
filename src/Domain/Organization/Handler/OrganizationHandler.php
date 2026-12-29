<?php

declare(strict_types=1);

namespace App\Domain\Organization\Handler;

use App\Domain\Billing\Exception\ActiveSubscriptionException;
use App\Domain\Billing\Exception\PlanLimitReachedException;
use App\Domain\Billing\Service\PlanCatalog;
use App\Domain\Billing\Service\SeatSyncService;
use App\Domain\Digest\Handler\DeliveryScheduleHandler;
use App\Domain\Organization\Exception\AlreadyMemberException;
use App\Domain\Organization\Exception\LastAdministratorException;
use App\Domain\Organization\Message\SendInvitationMessage;
use App\Domain\Organization\Service\OrganizationPolicy;
use App\Entity\Category;
use App\Entity\Feed;
use App\Entity\Organization;
use App\Entity\OrganizationActivity;
use App\Entity\OrganizationInvitation;
use App\Entity\OrganizationMember;
use App\Entity\Screen;
use App\Entity\Subscription;
use App\Entity\User;
use App\Infrastructure\Organization\InvitationToken;

use function count;

use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Uid\Uuid;

final readonly class OrganizationHandler
{
    /** Each team brings free sources and summaries, so one person cannot open them endlessly. */
    private const int MAX_TEAMS_MANAGED = 3;

    public function __construct(private EntityManagerInterface $entityManager, private OrganizationPolicy $policy, private InvitationToken $token, private MessageBusInterface $bus, private PlanCatalog $plans = new PlanCatalog(), private ?SeatSyncService $seatSync = null)
    {
    }

    /** @return list<Organization> */
    public function list(User $user): array
    {
        /** @var list<Organization> $result */
        $result = $this->entityManager->createQuery('SELECT o FROM '.Organization::class.' o JOIN o.members m WHERE m.user = :user')->setParameter('user', $user)->getResult();

        return $result;
    }

    public function create(User $user, string $name): Organization
    {
        if ($user->isDeleted() || $user->isProcessingRestricted()) {
            throw new AccessDeniedException();
        }

        return $this->entityManager->wrapInTransaction(function () use ($user, $name): Organization {
            // Simultaneous requests wait here, so the count stays true.
            $this->entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);

            if ($this->entityManager->getRepository(OrganizationMember::class)->count(['user' => $user, 'role' => 'admin']) >= self::MAX_TEAMS_MANAGED) {
                throw new PlanLimitReachedException('teams');
            }
            $organization = new Organization(trim($name))->setLocale($user->getLocale());
            $member = new OrganizationMember($organization, $user, 'admin');
            $this->entityManager->persist($organization);
            $this->entityManager->persist($member);
            $this->activity($organization, $user, 'workspace_created');

            return $organization;
        });
    }

    public function get(User $user, string $id, string $action = 'read'): Organization
    {
        $organization = Uuid::isValid($id) ? $this->entityManager->find(Organization::class, Uuid::fromString($id)) : null;

        if (!$organization instanceof Organization || null === $organization->roleFor($user)) {
            throw new NotFoundHttpException();
        }

        if (!$this->policy->allows($user, $organization, $action)) {
            throw new AccessDeniedException();
        }

        return $organization;
    }

    public function invite(User $user, string $id, string $email, string $role): OrganizationInvitation
    {
        $organization = $this->get($user, $id, 'manage');
        $email = mb_strtolower(trim($email));

        if ($organization->getMembers()->exists(static fn (int $key, OrganizationMember $member): bool => mb_strtolower($member->getUser()->getEmail()) === $email)) {
            throw new AlreadyMemberException();
        }
        // A new invitation replaces the previous one: its link stops working.
        foreach ($this->pendingInvitations($organization) as $pending) {
            if ($pending->getEmail() === $email) {
                $this->entityManager->remove($pending);
            }
        }
        $this->entityManager->flush();
        $this->memberLimit($organization, count($this->pendingInvitations($organization)));
        $invitation = new OrganizationInvitation($organization, $email, $role, $user);
        $this->entityManager->wrapInTransaction(function () use ($organization, $user, $invitation): void {
            // Someone may be taking this right away at the same moment, which also cancels the invitations sent before.
            $this->entityManager->refresh($organization, LockMode::PESSIMISTIC_WRITE);

            if (0 === $this->entityManager->getRepository(OrganizationMember::class)->count(['organization' => $organization, 'user' => $user, 'role' => 'admin'])) {
                throw new AccessDeniedException();
            }
            $this->entityManager->persist($invitation);
            $this->activity($organization, $user, 'member_invited');
        });
        $this->bus->dispatch(new SendInvitationMessage($invitation->getId()->toRfc4122()));

        return $invitation;
    }

    /** @return list<OrganizationInvitation> */
    public function pendingInvitations(Organization $organization): array
    {
        return $this->openInvitations(['organization' => $organization]);
    }

    /** @return list<OrganizationInvitation> what this person can accept without the email, once their address is verified */
    public function invitationsFor(User $user): array
    {
        return $user->isEmailVerified() ? $this->openInvitations(['email' => mb_strtolower($user->getEmail())]) : [];
    }

    public function cancelInvitation(User $user, string $id, string $invitationId): void
    {
        $organization = $this->get($user, $id, 'manage');
        $this->removeInvitation($this->pendingInvitations($organization), $invitationId);
    }

    public function declineInvitation(User $user, string $invitationId): void
    {
        $this->removeInvitation($this->invitationsFor($user), $invitationId);
    }

    /** @param list<OrganizationInvitation> $invitations */
    private function removeInvitation(array $invitations, string $id): void
    {
        $invitation = array_find($invitations, static fn (OrganizationInvitation $invitation): bool => $invitation->getId()->toRfc4122() === $id);

        if (!$invitation instanceof OrganizationInvitation) {
            throw new NotFoundHttpException();
        }
        $this->entityManager->remove($invitation);
        $this->entityManager->flush();
    }

    /**
     * @param array<string, mixed> $criteria
     *
     * @return list<OrganizationInvitation>
     */
    private function openInvitations(array $criteria): array
    {
        return array_values(array_filter(
            $this->entityManager->getRepository(OrganizationInvitation::class)->findBy([...$criteria, 'acceptedAt' => null], ['id' => 'ASC']),
            static fn (OrganizationInvitation $invitation): bool => $invitation->getExpiresAt() >= new DateTimeImmutable(),
        ));
    }

    /** A verified address proves as much as the signed link sent to it, so the signature may be missing but never wrong. */
    public function accept(User $user, string $id, string $signature): Organization
    {
        $invitation = Uuid::isValid($id) ? $this->entityManager->find(OrganizationInvitation::class, Uuid::fromString($id)) : null;

        if (!$invitation instanceof OrganizationInvitation || ('' !== $signature && !hash_equals($this->token->sign($invitation), $signature))
            || $invitation->getExpiresAt() < new DateTimeImmutable() || mb_strtolower($user->getEmail()) !== $invitation->getEmail() || !$user->isEmailVerified()) {
            throw new AccessDeniedException('Invitation unavailable.');
        }
        $organization = $invitation->getOrganization();
        $this->entityManager->wrapInTransaction(function () use ($organization, $invitation, $user): void {
            $this->entityManager->refresh($organization, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($invitation, LockMode::PESSIMISTIC_WRITE);

            if ($invitation->isAccepted()) {
                if (null === $organization->roleFor($user)) {
                    throw new AccessDeniedException('Invitation unavailable.');
                }

                return;
            }

            if (null === $organization->roleFor($user)) {
                $this->memberLimit($organization);
                $this->entityManager->persist(new OrganizationMember($organization, $user, $invitation->getRole()));
            }
            $invitation->accept();
            $this->seatSync?->queue($organization);
            $this->entityManager->persist(new OrganizationActivity($organization, $user, 'member_joined'));
        });

        return $organization;
    }

    public function changeMember(User $user, string $organizationId, string $memberId, ?string $role): void
    {
        $organization = $this->get($user, $organizationId, 'manage');
        $this->entityManager->wrapInTransaction(function () use ($organization, $memberId, $role, $user): void {
            $this->entityManager->refresh($organization, LockMode::PESSIMISTIC_WRITE);
            $member = null;
            $admins = 0;
            foreach ($organization->getMembers() as $candidate) {
                $this->entityManager->refresh($candidate, LockMode::PESSIMISTIC_WRITE);

                if ('admin' === $candidate->getRole()) {
                    ++$admins;
                }

                if ($candidate->getId()->toRfc4122() === $memberId) {
                    $member = $candidate;
                }
            }

            if (!$this->policy->allows($user, $organization, 'manage')) {
                throw new AccessDeniedException();
            }

            if (!$member instanceof OrganizationMember) {
                throw new NotFoundHttpException();
            }

            if ('admin' === $member->getRole() && 'admin' !== $role && $admins <= 1) {
                throw new LastAdministratorException();
            }

            if (null === $role) {
                $this->detach($organization, $member);
            } else {
                $member->setRole($role);
            }

            if ('admin' !== $role) {
                $this->cancelInvitationsFrom($organization, $member->getUser());
            }

            if (null === $role) {
                $this->seatSync?->queue($organization);
            }
            $this->entityManager->persist(new OrganizationActivity($organization, $user, null === $role ? 'member_removed' : 'role_changed'));
        });
    }

    /** The last one to leave closes the team. */
    public function leave(User $user, string $id): void
    {
        $organization = $this->get($user, $id);
        $this->entityManager->wrapInTransaction(function () use ($organization, $user): void {
            $this->entityManager->refresh($organization, LockMode::PESSIMISTIC_WRITE);
            $members = $this->entityManager->getRepository(OrganizationMember::class)->findBy(['organization' => $organization]);
            // The roles in memory may be older than the lock.
            array_walk($members, fn (OrganizationMember $member) => $this->entityManager->refresh($member, LockMode::PESSIMISTIC_WRITE));
            $own = array_find($members, static fn (OrganizationMember $member): bool => $member->getUser()->getId()->equals($user->getId()));

            if (!$own instanceof OrganizationMember) {
                throw new NotFoundHttpException();
            }

            if (1 === count($members)) {
                if (null !== $this->entityManager->getRepository(Subscription::class)->findOneBy(['organization' => $organization, 'status' => Subscription::OPEN_STATUSES])) {
                    throw new ActiveSubscriptionException();
                }
                $this->entityManager->remove($organization);

                return;
            }

            if (!array_any($members, static fn (OrganizationMember $member): bool => $member !== $own && 'admin' === $member->getRole())) {
                throw new LastAdministratorException();
            }
            $this->detach($organization, $own);
            $this->cancelInvitationsFrom($organization, $user);
            $this->seatSync?->queue($organization);
            $this->entityManager->persist(new OrganizationActivity($organization, $user, 'member_left'));
        });
    }

    /** Someone who no longer manages the team must not come back, or bring anyone, with an old invitation. */
    private function cancelInvitationsFrom(Organization $organization, User $user): void
    {
        $this->entityManager->createQuery('DELETE FROM '.OrganizationInvitation::class.' i WHERE i.organization = :organization AND i.invitedBy = :user AND i.acceptedAt IS NULL')
            ->setParameter('organization', $organization)->setParameter('user', $user)->execute();
    }

    /** The sources stay in the team: an administrator takes them over. */
    private function detach(Organization $organization, OrganizationMember $member): void
    {
        $organization->removeMember($member);
        $this->entityManager->remove($member);
        $this->entityManager->createQuery('DELETE FROM '.Screen::class.' s WHERE s.organization = :organization AND s.owner = :user')
            ->setParameter('organization', $organization)->setParameter('user', $member->getUser())->execute();
        $successor = $organization->getMembers()->findFirst(static fn (int $key, OrganizationMember $candidate): bool => 'admin' === $candidate->getRole());

        if (!$successor instanceof OrganizationMember) {
            throw new LastAdministratorException();
        }
        foreach ([Category::class, Feed::class] as $class) {
            $this->entityManager->createQuery('UPDATE '.$class.' e SET e.owner = :successor WHERE e.owner = :user AND e.organization = :organization')
                ->setParameter('successor', $successor->getUser())->setParameter('user', $member->getUser())->setParameter('organization', $organization)->execute();
        }
    }

    public function activity(Organization $organization, User $user, string $action): void
    {
        $this->entityManager->persist(new OrganizationActivity($organization, $user, $action));
        $this->entityManager->flush();
    }

    /** Pending invitations hold a place. */
    private function hasRoom(Organization $organization, int $pending): bool
    {
        $limit = $this->plans->limits($organization->getPlan())['members'];

        return $limit < 0 || $organization->getMembers()->count() + $pending < $limit;
    }

    private function memberLimit(Organization $organization, int $pending = 0): void
    {
        if (!$this->hasRoom($organization, $pending)) {
            throw new PlanLimitReachedException('members');
        }
    }

    /** @return array<string, mixed> */
    public function output(Organization $organization, User $user): array
    {
        return ['id' => $organization->getId()->toRfc4122(), 'name' => $organization->getName(), 'role' => $organization->roleFor($user), 'canManage' => $this->policy->allows($user, $organization, 'manage'), 'canEdit' => $this->policy->allows($user, $organization, 'write')];
    }

    /** @return array<string, mixed> email addresses and invitations are only for administrators */
    public function details(Organization $organization, User $user): array
    {
        $isAdmin = 'admin' === $organization->roleFor($user);
        $limit = $this->plans->limits($organization->getPlan())['members'];
        $pending = $this->pendingInvitations($organization);

        return [
            ...$this->output($organization, $user),
            'memberLimit' => $limit < 0 ? null : $limit,
            'placesTaken' => $organization->getMembers()->count() + count($pending),
            'canInvite' => $this->hasRoom($organization, count($pending)),
            'schedule' => DeliveryScheduleHandler::output($organization),
            'readingGoal' => $organization->getReadingGoal(),
            'members' => array_values($organization->getMembers()->map(static fn (OrganizationMember $member): array => [
                'id' => $member->getId()->toRfc4122(),
                'name' => $member->getUser()->getDisplayName(),
                'email' => $isAdmin ? $member->getUser()->getEmail() : null,
                'role' => $member->getRole(),
                'isYou' => $member->getUser()->getId()->equals($user->getId()),
            ])->toArray()),
            'invitations' => $isAdmin ? array_map(static fn (OrganizationInvitation $invitation): array => ['id' => $invitation->getId()->toRfc4122(), 'email' => $invitation->getEmail(), 'role' => $invitation->getRole()], $pending) : [],
        ];
    }
}
