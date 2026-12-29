<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Support\DTO\ContactInput;
use App\Domain\Support\DTO\TicketInput;
use App\Domain\Support\Handler\TicketHandler;
use App\Domain\Support\Message\SendContactMessage;
use App\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Tell the creator what is wrong or missing: in public with a ticket, or in private with a message. */
final readonly class SupportController
{
    public function __construct(private TicketHandler $tickets, private MessageBusInterface $bus, private RateLimiterFactoryInterface $supportLimiter, private string $contactEmail)
    {
    }

    #[Route('/api/v1/tickets', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        return new JsonResponse(['canOpen' => $this->tickets->configured(), 'canWrite' => '' !== $this->contactEmail, 'items' => $this->tickets->list($user)]);
    }

    #[Route('/api/v1/tickets/similar', methods: ['GET'])]
    public function similar(#[CurrentUser] User $user, #[MapQueryParameter] string $title = ''): JsonResponse
    {
        return new JsonResponse($this->tickets->similar($user, mb_substr($title, 0, 100)));
    }

    #[Route('/api/v1/tickets', methods: ['POST'])]
    public function create(#[CurrentUser] User $user, #[MapRequestPayload] TicketInput $input): Response
    {
        $this->limit($user);
        $this->tickets->create($user, $input);

        return new Response(status: 202);
    }

    #[Route('/api/v1/tickets/{id}/vote', methods: ['PUT'])]
    public function vote(#[CurrentUser] User $user, string $id): Response
    {
        $this->tickets->vote($user, $id);

        return new Response(status: 204);
    }

    #[Route('/api/v1/tickets/{id}/vote', methods: ['DELETE'])]
    public function unvote(#[CurrentUser] User $user, string $id): Response
    {
        $this->tickets->unvote($user, $id);

        return new Response(status: 204);
    }

    #[Route('/api/v1/contact', methods: ['POST'])]
    public function contact(#[CurrentUser] User $user, #[MapRequestPayload] ContactInput $input): Response
    {
        if ('' === $this->contactEmail) {
            throw new ServiceUnavailableHttpException(null, 'Contact is not available.');
        }
        $this->limit($user);
        $this->bus->dispatch(new SendContactMessage($user->getId()->toRfc4122(), trim($input->message)));

        return new Response(status: 202);
    }

    private function limit(User $user): void
    {
        $limit = $this->supportLimiter->create($user->getId()->toRfc4122())->consume();

        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()), 'Too many messages. Please retry later.');
        }
    }
}
