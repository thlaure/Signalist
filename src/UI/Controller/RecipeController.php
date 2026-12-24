<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Digest\DTO\RecipeInput;
use App\Domain\Digest\Handler\RecipeHandler;
use App\Domain\Organization\Handler\OrganizationHandler;
use App\Entity\Organization;
use App\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The same routes for a personal digest and for the digest of a team. */
final readonly class RecipeController
{
    private const string OWN = '/api/v1/digests/recipe';

    private const string TEAM = '/api/v1/organizations/{id}/digests/recipe';

    public function __construct(private RecipeHandler $recipes, private OrganizationHandler $teams, private RateLimiterFactoryInterface $recipeLimiter)
    {
    }

    #[Route(self::OWN, methods: ['GET'], priority: 1)]
    #[Route(self::TEAM, methods: ['GET'])]
    public function show(#[CurrentUser] User $user, ?string $id = null): JsonResponse
    {
        return new JsonResponse($this->recipes->show($user, $this->team($user, $id, 'read')));
    }

    #[Route(self::OWN, methods: ['DELETE'])]
    #[Route(self::TEAM, methods: ['DELETE'])]
    public function reset(#[CurrentUser] User $user, ?string $id = null): Response
    {
        $this->recipes->reset($this->team($user, $id, 'write') ?? $user);

        return new Response(status: 204);
    }

    #[Route(self::OWN.'/draft', methods: ['PUT'])]
    #[Route(self::TEAM.'/draft', methods: ['PUT'])]
    public function try(#[CurrentUser] User $user, #[MapRequestPayload] RecipeInput $input, ?string $id = null): Response
    {
        $team = $this->team($user, $id, 'write');

        // Each try costs up to twenty short calls to the AI.
        if (!$this->recipeLimiter->create($user->getId()->toRfc4122())->consume()->isAccepted()) {
            throw new TooManyRequestsHttpException(3600, 'Too many tries. Please retry later.');
        }
        $this->recipes->try($user, $input->words, $team);

        return new Response(status: 202);
    }

    #[Route(self::OWN.'/draft', methods: ['DELETE'])]
    #[Route(self::TEAM.'/draft', methods: ['DELETE'])]
    public function discard(#[CurrentUser] User $user, ?string $id = null): Response
    {
        $this->recipes->discard($user, $this->team($user, $id, 'write'));

        return new Response(status: 204);
    }

    #[Route(self::OWN.'/draft/keep', methods: ['POST'])]
    #[Route(self::TEAM.'/draft/keep', methods: ['POST'])]
    public function keep(#[CurrentUser] User $user, ?string $id = null): Response
    {
        $this->recipes->keep($user, $this->team($user, $id, 'write'));

        return new Response(status: 204);
    }

    private function team(User $user, ?string $id, string $action): ?Organization
    {
        return null === $id ? null : $this->teams->get($user, $id, $action);
    }
}
