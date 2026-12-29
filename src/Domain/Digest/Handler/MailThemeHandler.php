<?php

declare(strict_types=1);

namespace App\Domain\Digest\Handler;

use App\Domain\Digest\DTO\MailThemeInput;
use App\Entity\MailTheme;
use App\Entity\Organization;
use App\Entity\OrganizationMember;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/** The look of the emails: each person chooses theirs, and the administrators of a team choose the one of the team. */
final readonly class MailThemeHandler
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function get(User $user, ?Organization $team = null): MailTheme
    {
        return $this->find($user, $team) ?? new MailTheme();
    }

    public function save(User $user, MailThemeInput $input, ?Organization $team = null): void
    {
        $teams = $team instanceof Organization && $input->everyTeam ? $this->managedBy($user) : [$team];

        foreach ($teams as $target) {
            $theme = $this->find($user, $target) ?? new MailTheme($target instanceof Organization ? null : $user, $target);
            $theme->change($input->color, $input->style, $input->name, $input->logo);
            $this->entityManager->persist($theme);
        }
        $this->entityManager->flush();
    }

    public function reset(User $user, ?Organization $team = null): void
    {
        $theme = $this->find($user, $team);

        if ($theme instanceof MailTheme) {
            $this->entityManager->remove($theme);
            $this->entityManager->flush();
        }
    }

    private function find(User $user, ?Organization $team): ?MailTheme
    {
        return $this->entityManager->getRepository(MailTheme::class)->findOneBy($team instanceof Organization ? ['organization' => $team] : ['owner' => $user]);
    }

    /** @return list<Organization> */
    private function managedBy(User $user): array
    {
        return array_map(
            static fn (OrganizationMember $member): Organization => $member->getOrganization(),
            $this->entityManager->getRepository(OrganizationMember::class)->findBy(['user' => $user, 'role' => 'admin']),
        );
    }

    /** @return array{color: string, style: string, name: string, logo: ?string} */
    public static function output(MailTheme $theme): array
    {
        return ['color' => $theme->getColor(), 'style' => $theme->getStyle(), 'name' => $theme->getName(), 'logo' => $theme->getLogo()];
    }
}
