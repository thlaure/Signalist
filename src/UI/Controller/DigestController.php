<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Digest\Handler\DigestHandler;
use App\Domain\Digest\Handler\RequestFirstDigestHandler;
use App\Domain\Digest\Port\DigestIntelligenceInterface;
use App\Domain\Digest\Service\FirstDigestPolicy;
use App\Domain\Digest\Service\WeeklyPeriod;
use App\Entity\User;

use const DATE_ATOM;

use DateTimeImmutable;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/v1/digests')]
final readonly class DigestController
{
    public function __construct(private DigestHandler $handler, private DigestIntelligenceInterface $ai, private WeeklyPeriod $period, private FirstDigestPolicy $firstDigest, private RateLimiterFactoryInterface $firstDigestLimiter)
    {
    }

    #[Route('', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        return new JsonResponse([
            'items' => array_map(DigestHandler::output(...), $this->handler->list($user)),
            'configured' => $this->ai->configured(),
            'nextRunAt' => $this->period->cutoff(new DateTimeImmutable())->modify('+1 week')->format(DATE_ATOM),
            'canRequestFirst' => $this->firstDigest->allows($user),
        ]);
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
}
