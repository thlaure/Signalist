<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Auth\Command\LoginCommand;
use App\Domain\Auth\DTO\Input\LoginInput;
use App\Domain\Auth\Exception\EmailNotVerifiedException;
use App\Domain\Auth\Handler\LoginHandler;
use App\Infrastructure\Auth\AuthRateLimiter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final readonly class LoginController
{
    public function __construct(
        private LoginHandler $handler,
        private AuthRateLimiter $rateLimiter,
    ) {
    }

    #[Route('/api/v1/auth/login', methods: [Request::METHOD_POST])]
    public function __invoke(#[MapRequestPayload] LoginInput $input, Request $request): JsonResponse
    {
        $this->rateLimiter->consumeLogin($request, $input->email);

        try {
            $result = ($this->handler)(new LoginCommand(
                email: $input->email,
                password: $input->password,
            ));
        } catch (EmailNotVerifiedException $exception) {
            // The password was right.
            $this->rateLimiter->releaseLogin($request, $input->email);

            throw $exception;
        }

        $this->rateLimiter->releaseLogin($request, $input->email);

        return new JsonResponse($result, Response::HTTP_OK);
    }
}
