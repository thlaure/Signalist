<?php

declare(strict_types=1);

namespace App\Domain\Support\MessageHandler;

use App\Domain\Support\Message\SendContactMessage;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;
use Symfony\Component\Uid\Uuid;

#[AsMessageHandler]
final readonly class SendContactMessageHandler
{
    public function __construct(private EntityManagerInterface $entityManager, private MailerInterface $mailer, private string $mailSender, private string $contactEmail)
    {
    }

    public function __invoke(SendContactMessage $message): void
    {
        $user = $this->entityManager->find(User::class, Uuid::fromString($message->userId));

        if (!$user instanceof User || $user->isDeleted() || '' === $this->contactEmail) {
            return;
        }
        $this->mailer->send(new Email()
            ->from($this->mailSender)
            ->to($this->contactEmail)
            ->replyTo($user->getEmail())
            ->subject('Message depuis Signalist')
            ->text($message->text."\n\n-- \n".trim($user->getDisplayName().' <'.$user->getEmail().'>')));
    }
}
