<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Digest\DTO\ReadingGoalInput;
use App\Domain\Organization\Handler\OrganizationHandler;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The goal itself comes with the profile and with the team. */
final readonly class ReadingGoalController
{
    public function __construct(private OrganizationHandler $teams, private EntityManagerInterface $entityManager)
    {
    }

    #[Route('/api/v1/user/reading-goal', methods: ['PUT'])]
    #[Route('/api/v1/organizations/{id}/reading-goal', methods: ['PUT'])]
    public function save(#[CurrentUser] User $user, #[MapRequestPayload] ReadingGoalInput $input, ?string $id = null): Response
    {
        $scope = null === $id ? $user : $this->teams->get($user, $id, 'manage');
        $scope->setReadingGoal($input->goal);
        $this->entityManager->flush();

        return new Response(status: 204);
    }
}
