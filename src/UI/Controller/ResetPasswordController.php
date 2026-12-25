<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Auth\Command\ResetPasswordCommand;
use App\Domain\Auth\DTO\Input\ResetPasswordInput;
use App\Domain\Auth\Handler\ResetPasswordHandler;
use App\Infrastructure\Auth\AuthRateLimiter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ResetPasswordController
{
    public function __construct(
        private ResetPasswordHandler $handler,
        private AuthRateLimiter $rateLimiter,
    ) {
    }

    #[Route('/api/v1/auth/reset-password', methods: [Request::METHOD_POST])]
    public function __invoke(#[MapRequestPayload] ResetPasswordInput $input, Request $request): JsonResponse
    {
        $this->rateLimiter->consumeResetPassword($request);

        $user = ($this->handler)(new ResetPasswordCommand(
            userId: $input->userId,
            expiresAt: $input->expiresAt,
            signature: $input->signature,
            password: $input->password,
        ));

        // People often reset after several wrong guesses: let them log in right away.
        $this->rateLimiter->clearLoginFailures($request, $user->getEmail());

        return new JsonResponse(['reset' => true]);
    }
}
