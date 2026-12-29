<?php

declare(strict_types=1);

namespace App\Domain\Auth\MessageHandler;

use App\Domain\Auth\Message\SendVerificationEmailMessage;
use App\Domain\Auth\Port\EmailVerificationTokenGeneratorInterface;
use App\Domain\Auth\Port\UserRepositoryInterface;
use App\Domain\Auth\Service\AccountEmailFactory;
use App\Entity\User;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendVerificationEmailMessageHandler
{
    private const array TEXTS = [
        'en' => [
            'subject' => 'Confirm your email address for Signalist',
            'title' => 'Confirm your email address',
            'intro' => 'This is the last step to create your Signalist account.',
            'button' => 'Confirm my address',
            'expiry' => 'This link expires in 24 hours.',
            'ignore' => 'If you did not create an account, ignore this email.',
        ],
        'fr' => [
            'subject' => 'Confirme ton adresse mail pour Signalist',
            'title' => 'Confirme ton adresse mail',
            'intro' => 'C’est la dernière étape pour créer ton compte Signalist.',
            'button' => 'Confirmer mon adresse',
            'expiry' => 'Ce lien expire dans 24 heures.',
            'ignore' => 'Si tu n’as pas créé de compte, ignore ce mail.',
        ],
    ];

    public function __construct(
        private EmailVerificationTokenGeneratorInterface $tokenGenerator,
        private UserRepositoryInterface $users,
        private AccountEmailFactory $emails,
        private MailerInterface $mailer,
    ) {
    }

    public function __invoke(SendVerificationEmailMessage $message): void
    {
        $user = $this->users->find($message->userId);

        if (!$user instanceof User
            || $user->isDeleted()
            || $user->isEmailVerified()
            || $user->getEmail() !== $message->email
        ) {
            return;
        }

        $url = $this->tokenGenerator->generateSignedUrl($message->userId, $message->email);
        $this->mailer->send($this->emails->create($user, self::TEXTS, $url));
    }
}
