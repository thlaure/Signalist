<?php

declare(strict_types=1);

namespace App\Domain\Organization\MessageHandler;

use App\Domain\Organization\Message\SendInvitationMessage;
use App\Entity\OrganizationInvitation;
use App\Infrastructure\Organization\InvitationToken;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

use function sprintf;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;
use Symfony\Component\Uid\Uuid;

#[AsMessageHandler]
final readonly class SendInvitationMessageHandler
{
    private const array TEXTS = [
        'fr' => [
            'subject' => 'On t’invite dans l’équipe « %s » sur Signalist',
            'text' => "On t’invite dans l’équipe « %s » sur Signalist.\n\nVous partagez une liste de sites, et chacun reçoit le même mail le lundi avec les articles résumés.\n\nPour rejoindre l’équipe, ouvre ce lien dans les sept jours, avec un compte à cette adresse mail :\n%s\n\nTu ne connais pas cette équipe ? Ignore ce mail, il ne se passera rien.",
        ],
        'en' => [
            'subject' => 'You are invited to the team “%s” on Signalist',
            'text' => "You are invited to the team “%s” on Signalist.\n\nYou share a list of sites, and everyone gets the same email on Monday with the articles summarized.\n\nTo join the team, open this link within seven days, with an account at this email address:\n%s\n\nYou do not know this team? Ignore this email, nothing will happen.",
        ],
    ];

    public function __construct(private EntityManagerInterface $entityManager, private InvitationToken $token, private MailerInterface $mailer, private string $mailSender = 'noreply@signalist.app')
    {
    }

    public function __invoke(SendInvitationMessage $message): void
    {
        $invitation = $this->entityManager->find(OrganizationInvitation::class, Uuid::fromString($message->invitationId));

        if (!$invitation instanceof OrganizationInvitation || $invitation->isAccepted() || $invitation->getExpiresAt() < new DateTimeImmutable()) {
            return;
        }
        $team = $invitation->getOrganization();
        $texts = self::TEXTS['fr' === $team->getLocale() ? 'fr' : 'en'];
        $this->mailer->send(new Email()->from($this->mailSender)->to($invitation->getEmail())
            ->subject(sprintf($texts['subject'], $team->getName()))
            ->text(sprintf($texts['text'], $team->getName(), $this->token->url($invitation))));
    }
}
