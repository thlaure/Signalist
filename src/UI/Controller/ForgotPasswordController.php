<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Auth\Command\RequestPasswordResetCommand;
use App\Domain\Auth\DTO\Input\ForgotPasswordInput;
use App\Domain\Auth\Handler\RequestPasswordResetHandler;
use App\Infrastructure\Auth\AuthRateLimiter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ForgotPasswordController
{
    public function __construct(
        private RequestPasswordResetHandler $handler,
        private AuthRateLimiter $rateLimiter,
    ) {
    }

    #[Route('/api/v1/auth/forgot-password', methods: [Request::METHOD_POST])]
    public function __invoke(#[MapRequestPayload] ForgotPasswordInput $input, Request $request): JsonResponse
    {
        $this->rateLimiter->consumeForgotPassword($request, $input->email);
        ($this->handler)(new RequestPasswordResetCommand($input->email));

        return new JsonResponse(['sent' => true]);
    }
}
