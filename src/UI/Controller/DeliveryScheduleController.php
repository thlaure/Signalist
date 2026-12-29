<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Digest\DTO\DeliveryScheduleInput;
use App\Domain\Digest\Handler\DeliveryScheduleHandler;
use App\Domain\Organization\Handler\OrganizationHandler;
use App\Entity\User;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The schedule itself comes with the profile and with the team. */
final readonly class DeliveryScheduleController
{
    public function __construct(private DeliveryScheduleHandler $schedules, private OrganizationHandler $teams)
    {
    }

    #[Route('/api/v1/user/mail-schedule', methods: ['PUT'])]
    #[Route('/api/v1/organizations/{id}/mail-schedule', methods: ['PUT'])]
    public function save(#[CurrentUser] User $user, #[MapRequestPayload] DeliveryScheduleInput $input, ?string $id = null): Response
    {
        $this->schedules->save(null === $id ? $user : $this->teams->get($user, $id, 'manage'), $input->toSchedule());

        return new Response(status: 204);
    }
}
