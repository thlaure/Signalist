<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Organization\MessageHandler;

use App\Domain\Auth\Service\AccountEmailFactory;
use App\Domain\Organization\Message\SendInvitationMessage;
use App\Domain\Organization\MessageHandler\SendInvitationMessageHandler;
use App\Entity\Organization;
use App\Entity\OrganizationInvitation;
use App\Entity\User;
use App\Infrastructure\Organization\InvitationToken;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class SendInvitationMessageHandlerTest extends TestCase
{
    public function testTheEmailSaysWhoInvitesAndHasAButton(): void
    {
        $email = $this->send('Léa', 'Équipe <b> & produit');
        $html = (string) $email->getHtmlBody();
        $text = (string) $email->getTextBody();

        $this->assertSame('max@example.test', $email->getTo()[0]->getAddress());
        $this->assertStringContainsString("Léa t’invite dans l’équipe «\u{a0}Équipe <b> & produit\u{a0}»", $text);
        $this->assertStringContainsString("Léa t’invite dans l’équipe «\u{a0}Équipe &lt;b&gt; &amp; produit\u{a0}»", $html);
        $this->assertStringContainsString('à l’adresse max@example.test', $text);
        $this->assertMatchesRegularExpression('#<a href="http://localhost/invitations\?id=[^"]+&amp;signature=[0-9a-f]{64}"[^>]*>Voir l’invitation</a>#', $html);
    }

    public function testTheInvitedPersonCanReadWhatHappensToTheirAddress(): void
    {
        $this->assertStringNotContainsString('/privacy', (string) $this->send('Léa', 'Les Devs')->getTextBody(), 'No site, no link.');

        $email = $this->send('Léa', 'Les Devs', 'https://signalist.example');
        $this->assertStringContainsString('https://signalist.example/fr/privacy', (string) $email->getTextBody());
        $this->assertStringContainsString('href="https://signalist.example/fr/privacy', (string) $email->getHtmlBody());
    }

    #[TestWith([''])]
    #[TestWith(['  '])]
    #[TestWith(['Gagne sur http://evil.test'])]
    #[TestWith(['www.evil.test'])]
    public function testANameThatIsMissingOrHoldsALinkStaysOut(string $name): void
    {
        $email = $this->send($name, 'Les Devs');

        $this->assertStringContainsString("Quelqu’un t’invite dans l’équipe «\u{a0}Les Devs\u{a0}»", (string) $email->getTextBody());
        $this->assertStringNotContainsString('evil', $email->toString());
    }

    public function testMailAppsMakeNoLinkFromAName(): void
    {
        $text = (string) $this->send('promo.example', 'Node.js')->getTextBody();

        $this->assertStringNotContainsString('promo.example', $text);
        $this->assertStringNotContainsString('Node.js', $text);
    }

    private function send(string $inviter, string $team, string $siteUrl = ''): Email
    {
        $organization = new Organization($team);
        $organization->setLocale('fr');
        $user = new User()->setEmail('lea@example.test');
        $user->setDisplayName($inviter);
        $invitation = new OrganizationInvitation($organization, 'max@example.test', 'curator', $user);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn($invitation);
        $sent = null;
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(static function (Email $email) use (&$sent): void {
            $sent = $email;
        });

        new SendInvitationMessageHandler($entityManager, new InvitationToken('secret', 'http://localhost'), new AccountEmailFactory('sender@example.test'), $mailer, $siteUrl)(new SendInvitationMessage($invitation->getId()->toRfc4122()));

        $this->assertInstanceOf(Email::class, $sent);

        return $sent;
    }
}
