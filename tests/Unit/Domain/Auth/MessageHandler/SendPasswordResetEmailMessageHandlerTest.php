<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Auth\MessageHandler;

use App\Domain\Auth\Message\SendPasswordResetEmailMessage;
use App\Domain\Auth\MessageHandler\SendPasswordResetEmailMessageHandler;
use App\Domain\Auth\Port\PasswordResetLinkInterface;
use App\Domain\Auth\Port\UserRepositoryInterface;
use App\Domain\Auth\Service\AccountEmailFactory;
use App\Entity\User;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class SendPasswordResetEmailMessageHandlerTest extends TestCase
{
    #[DataProvider('locales')]
    public function testMailIsSentInTheUsersLanguage(string $locale, string $subject, string $expiry): void
    {
        $user = new User()->setEmail('owner@example.com')->setPassword('hash')->setLocale($locale);
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())->method('send')->willReturnCallback(function (Email $mail) use ($locale, $subject, $expiry): void {
            $this->assertSame('sender@example.com', $mail->getFrom()[0]->getAddress());
            $this->assertSame('owner@example.com', $mail->getTo()[0]->getAddress());
            $this->assertSame($subject, $mail->getSubject());
            $html = $mail->getHtmlBody();
            $text = $mail->getTextBody();
            $this->assertIsString($html);
            $this->assertIsString($text);
            $this->assertStringContainsString('lang="'.$locale.'"', $html);
            $this->assertStringContainsString('reset?a=1&amp;b=2', $html);
            $this->assertStringContainsString('reset?a=1&b=2', $text);
            $this->assertStringContainsString($expiry, $text);
        });
        $this->handle($user, $mailer);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function locales(): iterable
    {
        yield 'English' => ['en', 'Choose a new Signalist password', 'expires in 1 hour'];
        yield 'French' => ['fr', 'Choisis un nouveau mot de passe Signalist', 'expire dans 1 heure'];
    }

    public function testUnknownAndDeletedAccountsReceiveNothing(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->never())->method('send');
        $this->handle(null, $mailer);
        $this->handle(new User()->setEmail('owner@example.com')->setDeletedAt(new DateTimeImmutable()), $mailer);
    }

    private function handle(?User $user, MailerInterface $mailer): void
    {
        $link = $this->createMock(PasswordResetLinkInterface::class);
        $link->method('generate')->willReturn('https://app.example.com/reset?a=1&b=2');
        $users = $this->createMock(UserRepositoryInterface::class);
        $users->method('findByEmail')->willReturn($user);
        $emails = new AccountEmailFactory('sender@example.com');

        new SendPasswordResetEmailMessageHandler($link, $users, $emails, $mailer)(new SendPasswordResetEmailMessage('owner@example.com'));
    }
}
