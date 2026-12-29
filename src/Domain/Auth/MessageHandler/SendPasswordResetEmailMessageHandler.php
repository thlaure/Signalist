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
            'subject' => 'Choose a new Signalist password',
            'title' => 'Choose a new password',
            'intro' => 'You asked for a link to change your password.',
            'button' => 'Choose a new password',
            'expiry' => 'This link expires in 1 hour and works only once.',
            'ignore' => 'If you didn’t ask for this, ignore this email. Your password won’t change.',
        ],
        'fr' => [
            'subject' => 'Choisis un nouveau mot de passe Signalist',
            'title' => 'Choisis un nouveau mot de passe',
            'intro' => 'Tu as demandé un lien pour changer ton mot de passe.',
            'button' => 'Choisir un nouveau mot de passe',
            'expiry' => 'Ce lien expire dans 1 heure et ne marche qu’une fois.',
            'ignore' => 'Si tu n’as rien demandé, ignore ce mail : ton mot de passe ne change pas.',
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
