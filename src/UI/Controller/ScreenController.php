<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Organization\Handler\OrganizationHandler;
use App\Domain\Screen\DTO\ScreenFailureInput;
use App\Domain\Screen\DTO\ScreenRequestInput;
use App\Domain\Screen\Handler\ScreenHandler;
use App\Entity\Organization;
use App\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The same routes for the screen of one person and for the screen of a team. */
final readonly class ScreenController
{
    private const string OWN = '/api/v1/screen';

    private const string TEAM = '/api/v1/organizations/{id}/screen';

    public function __construct(private ScreenHandler $screens, private OrganizationHandler $teams, private RateLimiterFactoryInterface $screenLimiter)
    {
    }

    #[Route(self::OWN, methods: ['GET'])]
    #[Route(self::TEAM, methods: ['GET'])]
    public function show(#[CurrentUser] User $user, ?string $id = null): JsonResponse
    {
        return new JsonResponse($this->screens->show($user, $this->team($user, $id, 'read')));
    }

    #[Route(self::OWN, methods: ['DELETE'])]
    #[Route(self::TEAM, methods: ['DELETE'])]
    public function restoreOriginal(#[CurrentUser] User $user, ?string $id = null): Response
    {
        $this->screens->restoreOriginal($user, $this->team($user, $id, 'write'));

        return new Response(status: 204);
    }

    #[Route(self::OWN.'/trial', methods: ['PUT'])]
    #[Route(self::TEAM.'/trial', methods: ['PUT'])]
    public function ask(#[CurrentUser] User $user, #[MapRequestPayload] ScreenRequestInput $input, ?string $id = null): Response
    {
        $team = $this->team($user, $id, 'write');

        if (!$this->screenLimiter->create($user->getId()->toRfc4122())->consume()->isAccepted()) {
            throw new TooManyRequestsHttpException(3600, 'Too many changes. Please retry later.');
        }
        $this->screens->ask($user, $input->words, $team);

        return new Response(status: 202);
    }

    #[Route(self::OWN.'/trial', methods: ['DELETE'])]
    #[Route(self::TEAM.'/trial', methods: ['DELETE'])]
    public function discard(#[CurrentUser] User $user, ?string $id = null): Response
    {
        $this->screens->discard($user, $this->team($user, $id, 'write'));

        return new Response(status: 204);
    }

    #[Route(self::OWN.'/trial/keep', methods: ['POST'])]
    #[Route(self::TEAM.'/trial/keep', methods: ['POST'])]
    public function keep(#[CurrentUser] User $user, ?string $id = null): Response
    {
        $this->screens->keep($user, $this->team($user, $id, 'write'));

        return new Response(status: 204);
    }

    #[Route(self::OWN.'/trial/failure', methods: ['POST'])]
    #[Route(self::TEAM.'/trial/failure', methods: ['POST'])]
    public function reportFailure(#[CurrentUser] User $user, #[MapRequestPayload] ScreenFailureInput $input, ?string $id = null): Response
    {
        $this->screens->reportFailure($user, $input->id, $input->error, $this->team($user, $id, 'write'));

        return new Response(status: 204);
    }

    private function team(User $user, ?string $id, string $action): ?Organization
    {
        return null === $id ? null : $this->teams->get($user, $id, $action);
    }
}
