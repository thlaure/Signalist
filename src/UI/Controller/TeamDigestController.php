<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Digest\DTO\SourceInput;
use App\Domain\Digest\DTO\SourceSelectionInput;
use App\Domain\Digest\Handler\RequestFirstTeamDigestHandler;
use App\Domain\Digest\Handler\SourceHandler;
use App\Domain\Digest\Service\FirstDigestPolicy;
use App\Domain\Digest\Service\ReadingPage;
use App\Domain\Organization\Handler\OrganizationHandler;
use App\Entity\User;
use App\Infrastructure\Exception\ProblemException;

use function count;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The sources and the digest of a team. Members read, administrators and editors write. */
#[Route('/api/v1/organizations/{id}')]
final readonly class TeamDigestController
{
    public function __construct(private OrganizationHandler $teams, private SourceHandler $sources, private FirstDigestPolicy $firstDigest)
    {
    }

    #[Route('/sources', methods: ['GET'])]
    public function sources(#[CurrentUser] User $user, string $id): JsonResponse
    {
        return new JsonResponse($this->sources->list($this->teams->get($user, $id)));
    }

    #[Route('/sources', methods: ['POST'])]
    public function addSource(#[CurrentUser] User $user, string $id, #[MapRequestPayload] SourceInput $input): JsonResponse
    {
        return new JsonResponse(SourceHandler::output($this->sources->create($user, $input->url, $this->teams->get($user, $id, 'write'))), Response::HTTP_CREATED);
    }

    #[Route('/sources/selection', methods: ['PUT'])]
    public function selectSources(#[CurrentUser] User $user, string $id, #[MapRequestPayload] SourceSelectionInput $input): Response
    {
        $this->sources->select($this->teams->get($user, $id, 'write'), $input->ids);

        return new Response(status: 204);
    }

    #[Route('/sources/{sourceId}', methods: ['DELETE'])]
    public function removeSource(#[CurrentUser] User $user, string $id, string $sourceId): Response
    {
        $this->sources->remove($this->teams->get($user, $id, 'write'), $sourceId);

        return new Response(status: 204);
    }

    #[Route('/digests', methods: ['GET'])]
    public function digests(#[CurrentUser] User $user, string $id, ReadingPage $page): JsonResponse
    {
        return new JsonResponse($page->team($user, $this->teams->get($user, $id)));
    }

    /** Whether the first email can leave now, how many members get it, and otherwise why not. */
    #[Route('/digests/first', methods: ['GET'])]
    public function firstDigest(#[CurrentUser] User $user, string $id): JsonResponse
    {
        $team = $this->teams->get($user, $id);
        $refusal = $this->firstDigest->teamRefusal($team);

        return new JsonResponse([
            'canRequest' => !$refusal instanceof ProblemException,
            'reason' => $refusal instanceof ProblemException ? basename($refusal->type) : null,
            'recipients' => count($this->firstDigest->recipients($team)),
        ]);
    }

    #[Route('/digests/first', methods: ['POST'])]
    public function requestFirstDigest(#[CurrentUser] User $user, string $id, RequestFirstTeamDigestHandler $request): JsonResponse
    {
        return new JsonResponse(['recipients' => $request($this->teams->get($user, $id, 'write'))], Response::HTTP_ACCEPTED);
    }
}
