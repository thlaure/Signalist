<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Auth\Command\ResendVerificationCommand;
use App\Domain\Auth\DTO\Input\ResendVerificationInput;
use App\Domain\Auth\Handler\ResendVerificationHandler;
use App\Infrastructure\Auth\AuthRateLimiter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ResendVerificationController
{
    public function __construct(
        private ResendVerificationHandler $handler,
        private AuthRateLimiter $rateLimiter,
    ) {
    }

    #[Route('/api/v1/auth/resend-verification', methods: [Request::METHOD_POST])]
    public function __invoke(#[MapRequestPayload] ResendVerificationInput $input, Request $request): JsonResponse
    {
        $this->rateLimiter->consumeResendVerification($request, $input->email);
        ($this->handler)(new ResendVerificationCommand(
            email: $input->email,
        ));

        return new JsonResponse(['sent' => true], Response::HTTP_OK);
    }
}
