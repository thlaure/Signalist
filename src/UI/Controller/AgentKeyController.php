<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Agent\DTO\AgentKeyInput;
use App\Domain\Agent\Handler\AgentKeyHandler;
use App\Entity\User;

use function count;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/v1/user/agent-keys')]
final readonly class AgentKeyController
{
    public function __construct(private AgentKeyHandler $keys, private string $backendUrl)
    {
    }

    #[Route('', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        $keys = $this->keys->list($user);

        return new JsonResponse(['items' => array_map(AgentKeyHandler::output(...), $keys), 'canCreate' => count($keys) < AgentKeyHandler::MAX_KEYS, 'url' => rtrim($this->backendUrl, '/').'/mcp/']);
    }

    #[Route('', methods: ['POST'])]
    public function create(#[CurrentUser] User $user, #[MapRequestPayload] AgentKeyInput $input): JsonResponse
    {
        [$key, $token] = $this->keys->create($user, $input->name);

        return new JsonResponse([...AgentKeyHandler::output($key), 'token' => $token], Response::HTTP_CREATED, ['Cache-Control' => 'no-store']);
    }

    #[Route('/{id}', methods: ['DELETE'])]
    public function revoke(#[CurrentUser] User $user, string $id): Response
    {
        $this->keys->revoke($user, $id);

        return new Response(status: 204);
    }
}
