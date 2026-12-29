<?php

declare(strict_types=1);

namespace App\Domain\Organization\MessageHandler;

use App\Domain\Auth\Service\AccountEmailFactory;
use App\Domain\Organization\Message\SendInvitationMessage;
use App\Entity\OrganizationInvitation;
use App\Infrastructure\Organization\InvitationToken;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

use function sprintf;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;

#[AsMessageHandler]
final readonly class SendInvitationMessageHandler
{
    private const array TEXTS = [
        'fr' => [
            'subject' => 'Invitation dans l’équipe « %s » sur Signalist',
            'title' => "%s t’invite dans l’équipe «\u{a0}%s\u{a0}»",
            'anonymous' => 'Quelqu’un',
            'intro' => 'Les membres partagent une liste de sites et reçoivent un mail chaque semaine, avec les nouveaux articles résumés.',
            'button' => 'Voir l’invitation',
            'expiry' => 'Tu as sept jours pour l’accepter, avec un compte Signalist à l’adresse %s.',
            'ignore' => 'Si tu ne connais pas cette équipe, ignore ce mail : ton adresse sera effacée.',
            'privacy' => 'Confidentialité',
            'privacyPath' => '/fr/privacy',
        ],
        'en' => [
            'subject' => 'Invitation to the team “%s” on Signalist',
            'title' => '%s has invited you to the team “%s”',
            'anonymous' => 'Someone',
            'intro' => 'Members share a list of sites and get an email every week with the new articles, summarized.',
            'button' => 'See the invitation',
            'expiry' => 'You have seven days to accept it, with a Signalist account for %s.',
            'ignore' => 'If you don’t know this team, ignore this email: your address will be erased.',
            'privacy' => 'Privacy',
            'privacyPath' => '/privacy',
        ],
    ];

    public function __construct(private EntityManagerInterface $entityManager, private InvitationToken $token, private AccountEmailFactory $emails, private MailerInterface $mailer, private string $siteUrl = '')
    {
    }

    public function __invoke(SendInvitationMessage $message): void
    {
        $invitation = $this->entityManager->find(OrganizationInvitation::class, Uuid::fromString($message->invitationId));

        if (!$invitation instanceof OrganizationInvitation || $invitation->isAccepted() || $invitation->getExpiresAt() < new DateTimeImmutable()) {
            return;
        }
        $team = $invitation->getOrganization();
        $locale = 'fr' === $team->getLocale() ? 'fr' : 'en';
        $texts = self::TEXTS[$locale];
        $name = $this->withoutLink($team->getName());
        $inviter = $this->withoutLink($invitation->getInviterName() ?? $texts['anonymous']);
        $this->mailer->send($this->emails->build($invitation->getEmail(), $locale, [
            'subject' => sprintf($texts['subject'], $name),
            'title' => sprintf($texts['title'], $inviter, $name),
            'intro' => $texts['intro'],
            'button' => $texts['button'],
            'expiry' => sprintf($texts['expiry'], $invitation->getEmail()),
            'ignore' => $texts['ignore'],
        ], $this->token->url($invitation), '' === $this->siteUrl ? null : ['label' => $texts['privacy'], 'url' => rtrim($this->siteUrl, '/').$texts['privacyPath']]));
    }

    /** Mail apps turn names such as “Node.js” or “promo.example” into links: this invisible character prevents it. */
    private function withoutLink(string $name): string
    {
        return str_replace('.', ".\u{2060}", $name);
    }
}
