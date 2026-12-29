<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Digest\DTO\MailThemeInput;
use App\Domain\Digest\Handler\MailThemeHandler;
use App\Domain\Digest\Service\DigestEmailFactory;
use App\Domain\Organization\Handler\OrganizationHandler;
use App\Entity\MailTheme;
use App\Entity\Organization;
use App\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The same routes for the emails of one person and for those of a team. */
final readonly class MailThemeController
{
    private const string OWN = '/api/v1/user/mail-theme';

    private const string TEAM = '/api/v1/organizations/{id}/mail-theme';

    public function __construct(private MailThemeHandler $themes, private OrganizationHandler $teams, private DigestEmailFactory $emails)
    {
    }

    #[Route(self::OWN, methods: ['GET'])]
    #[Route(self::TEAM, methods: ['GET'])]
    public function show(#[CurrentUser] User $user, ?string $id = null): JsonResponse
    {
        return new JsonResponse(MailThemeHandler::output($this->themes->get($user, $this->team($user, $id))));
    }

    #[Route(self::OWN, methods: ['PUT'])]
    #[Route(self::TEAM, methods: ['PUT'])]
    public function save(#[CurrentUser] User $user, #[MapRequestPayload] MailThemeInput $input, ?string $id = null): Response
    {
        $this->themes->save($user, $input, $this->team($user, $id));

        return new Response(status: 204);
    }

    #[Route(self::OWN, methods: ['DELETE'])]
    #[Route(self::TEAM, methods: ['DELETE'])]
    public function reset(#[CurrentUser] User $user, ?string $id = null): Response
    {
        $this->themes->reset($user, $this->team($user, $id));

        return new Response(status: 204);
    }

    /** The real template with sample articles, so what is shown is what will be sent. */
    #[Route(self::OWN.'/preview', methods: ['POST'])]
    #[Route(self::TEAM.'/preview', methods: ['POST'])]
    public function preview(#[CurrentUser] User $user, #[MapRequestPayload] MailThemeInput $input, ?string $id = null): JsonResponse
    {
        $theme = new MailTheme()->change($input->color, $input->style, $input->name, $input->logo);

        return new JsonResponse(['html' => $this->emails->preview($user, $theme, $this->team($user, $id))]);
    }

    private function team(User $user, ?string $id): ?Organization
    {
        return null === $id ? null : $this->teams->get($user, $id, 'manage');
    }
}
