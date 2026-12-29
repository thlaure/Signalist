<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Auth\MessageHandler;

use App\Domain\Auth\Message\SendVerificationEmailMessage;
use App\Domain\Auth\MessageHandler\SendVerificationEmailMessageHandler;
use App\Domain\Auth\Port\EmailVerificationTokenGeneratorInterface;
use App\Domain\Auth\Port\UserRepositoryInterface;
use App\Domain\Auth\Service\AccountEmailFactory;
use App\Entity\User;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class SendVerificationEmailMessageHandlerTest extends TestCase
{
    public function testDeletedAccountCannotReceiveQueuedVerificationMail(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->never())->method('send');
        $this->handle($this->user()->setDeletedAt(new DateTimeImmutable()), $mailer);
    }

    public function testMailUsesConfiguredSenderAndEscapesSignedLink(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())->method('send')->willReturnCallback(function (Email $mail): void {
            $this->assertSame('sender@example.com', $mail->getFrom()[0]->getAddress());
            $this->assertSame('owner@example.com', $mail->getTo()[0]->getAddress());
            $this->assertSame('Confirm your email address for Signalist', $mail->getSubject());
            $body = $mail->getHtmlBody();
            $this->assertIsString($body);
            $this->assertStringContainsString('&amp;b=&quot;quoted&quot;', $body);
            $this->assertStringContainsString('Confirm my address', $body);
            $this->assertStringContainsString('If you did not create an account, ignore this email.', $body);
        });
        $this->handle($this->user(), $mailer);
    }

    public function testMailIsWrittenInTheUsersLanguage(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())->method('send')->willReturnCallback(function (Email $mail): void {
            $this->assertSame('Confirme ton adresse mail pour Signalist', $mail->getSubject());
            $body = $mail->getHtmlBody();
            $this->assertIsString($body);
            $this->assertStringContainsString('lang="fr"', $body);
            $this->assertStringContainsString('Ce lien expire dans 24 heures.', $body);
            $this->assertStringNotContainsString('email', $body);
        });
        $this->handle($this->user()->setLocale('fr'), $mailer);
    }

    private function user(): User
    {
        return new User()->setEmail('owner@example.com')->setPassword('hash');
    }

    private function handle(User $user, MailerInterface $mailer): void
    {
        $tokens = $this->createMock(EmailVerificationTokenGeneratorInterface::class);
        $tokens->method('generateSignedUrl')->willReturn('https://app.example.com/verify?a=1&b="quoted"');
        $users = $this->createMock(UserRepositoryInterface::class);
        $users->method('find')->willReturn($user);
        $emails = new AccountEmailFactory('sender@example.com');
        $message = new SendVerificationEmailMessage($user->getId()->toRfc4122(), $user->getEmail());

        new SendVerificationEmailMessageHandler($tokens, $users, $emails, $mailer)($message);
    }
}
