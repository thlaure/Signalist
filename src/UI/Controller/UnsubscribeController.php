<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Privacy\Handler\UnsubscribeHandler;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** One-click unsubscribe (RFC 8058). POST only: mail scanners follow links with GET. */
final readonly class UnsubscribeController
{
    public function __construct(private UnsubscribeHandler $handler)
    {
    }

    #[Route('/api/v1/unsubscribe', methods: [Request::METHOD_POST])]
    public function __invoke(Request $request): JsonResponse
    {
        ($this->handler)(
            $request->query->getString('userId'),
            $request->query->getString('signature'),
        );

        return new JsonResponse(['unsubscribed' => true]);
    }
}
