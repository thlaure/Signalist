<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Digest\DTO\RatingInput;
use App\Domain\Digest\DTO\ReadInput;
use App\Domain\Digest\Handler\DigestHandler;
use App\Domain\Digest\Handler\RequestFirstDigestHandler;
use App\Domain\Digest\Service\ReadingPage;
use App\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/v1/digests')]
final readonly class DigestController
{
    public function __construct(private DigestHandler $handler, private ReadingPage $page, private RateLimiterFactoryInterface $firstDigestLimiter)
    {
    }

    #[Route('', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        return new JsonResponse($this->page->own($user));
    }

    #[Route('/first', methods: ['POST'])]
    public function requestFirst(#[CurrentUser] User $user, RequestFirstDigestHandler $request): JsonResponse
    {
        // A failed first digest can be asked again, but each try may keep the AI busy for minutes.
        if (!$this->firstDigestLimiter->create($user->getId()->toRfc4122())->consume()->isAccepted()) {
            throw new TooManyRequestsHttpException(3600, 'Too many tries. Please retry later.');
        }

        return new JsonResponse(DigestHandler::output($request($user)), Response::HTTP_ACCEPTED);
    }

    #[Route('/{id}', methods: ['GET'])]
    public function get(#[CurrentUser] User $user, string $id): JsonResponse
    {
        return new JsonResponse(DigestHandler::output($this->handler->get($user, $id)));
    }

    /** Apart from the email: there can be dozens of them, and few people look. */
    #[Route('/{id}/discarded', methods: ['GET'])]
    public function discarded(#[CurrentUser] User $user, string $id): JsonResponse
    {
        return new JsonResponse($this->handler->get($user, $id)->getDiscarded());
    }

    #[Route('/{id}/read', methods: ['PUT'])]
    public function read(#[CurrentUser] User $user, string $id, #[MapRequestPayload] ReadInput $input): Response
    {
        $this->handler->markRead($user, $id, $input->url, $input->isRead);

        return new Response(status: 204);
    }

    #[Route('/{id}/rating', methods: ['PUT'])]
    public function rate(#[CurrentUser] User $user, string $id, #[MapRequestPayload] RatingInput $input): Response
    {
        $this->handler->rate($user, $id, $input->url, $input->isUseful);

        return new Response(status: 204);
    }
}
