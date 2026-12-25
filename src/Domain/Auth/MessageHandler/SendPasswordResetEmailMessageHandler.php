<?php

declare(strict_types=1);

namespace App\Domain\Auth\MessageHandler;

use App\Domain\Auth\Message\SendPasswordResetEmailMessage;
use App\Domain\Auth\Port\PasswordResetLinkInterface;
use App\Domain\Auth\Port\UserRepositoryInterface;
use App\Domain\Auth\Service\AccountEmailFactory;
use App\Entity\User;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendPasswordResetEmailMessageHandler
{
    private const array TEXTS = [
        'en' => [
            'subject' => 'Reset your Signalist password',
            'title' => 'Reset your password',
            'intro' => 'Click the button below to choose a new password:',
            'button' => 'Choose a new password',
            'expiry' => 'This link expires in 1 hour and works only once.',
            'ignore' => 'If you did not ask for this, ignore this email: your password stays the same.',
        ],
        'fr' => [
            'subject' => 'Change ton mot de passe Signalist',
            'title' => 'Change ton mot de passe',
            'intro' => 'Clique sur le bouton ci-dessous pour choisir un nouveau mot de passe :',
            'button' => 'Choisir un nouveau mot de passe',
            'expiry' => 'Ce lien expire dans 1 heure et ne fonctionne qu’une seule fois.',
            'ignore' => 'Si tu n’as rien demandé, ignore ce mail : ton mot de passe reste inchangé.',
        ],
    ];

    public function __construct(
        private PasswordResetLinkInterface $resetLink,
        private UserRepositoryInterface $users,
        private AccountEmailFactory $emails,
        private MailerInterface $mailer,
    ) {
    }

    public function __invoke(SendPasswordResetEmailMessage $message): void
    {
        $user = $this->users->findByEmail($message->email);

        if (!$user instanceof User || $user->isDeleted()) {
            return;
        }

        $this->mailer->send($this->emails->create($user, self::TEXTS, $this->resetLink->generate($user)));
    }
}
