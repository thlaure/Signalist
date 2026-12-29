<?php

declare(strict_types=1);

namespace App\Tests\Integration\Digest;

use App\Domain\Digest\Handler\MailThemeHandler;
use App\Domain\Digest\Port\RatingLinkInterface;
use App\Domain\Digest\Service\DigestEmailFactory;
use App\Domain\Privacy\Port\UnsubscribeLinkInterface;
use App\Entity\User;
use App\Entity\WeeklyDigest;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Twig\Environment;

final class DigestEmailTest extends KernelTestCase
{
    public function testFrenchEmailIsReadableInBothFormats(): void
    {
        $user = $this->user('fr');
        $email = $this->email($user, WeeklyDigest::KIND_WEEKLY, 2);
        $links = self::getContainer()->get(UnsubscribeLinkInterface::class);

        $this->assertSame('2 articles à lire, dont : Titre 1', $email->getSubject());
        foreach ([$email->getHtmlBody(), $email->getTextBody()] as $body) {
            $this->assertIsString($body);
            $body = html_entity_decode($body);
            foreach (['Tes articles de la semaine', 'Résumé 1', 'https://example.com/1', 'Source', 'Résumés écrits par une IA, qui peut se tromper', '/digests/', 'Arrêter les mails', $links->pageUrl($user)] as $expected) {
                $this->assertStringContainsString($expected, $body);
            }
        }
        $headers = $email->getHeaders();
        $this->assertSame('<'.$links->oneClickUrl($user).'>', $headers->get('List-Unsubscribe')?->getBody());
        $this->assertSame('List-Unsubscribe=One-Click', $headers->get('List-Unsubscribe-Post')?->getBody());
        // Mail clients need the link in one piece: encoding or folding would break it.
        $this->assertStringContainsString('List-Unsubscribe: <'.$links->oneClickUrl($user).'>', str_replace("\r\n ", ' ', $email->toString()));
    }

    public function testEachArticleCanBeRatedFromTheEmail(): void
    {
        self::bootKernel();
        $digest = new WeeklyDigest($this->user('fr'), '2026-12-21');
        $digest->complete([['title' => 'Titre', 'url' => 'https://example.com/1', 'source' => 'Source', 'summary' => 'Résumé']]);
        $html = html_entity_decode((string) self::getContainer()->get(DigestEmailFactory::class)->create($digest)->getHtmlBody());
        $ratings = self::getContainer()->get(RatingLinkInterface::class);
        foreach (['Utile' => true, 'Pas pour moi' => false] as $label => $isUseful) {
            $this->assertMatchesRegularExpression('~href="'.preg_quote($ratings->url($digest, 0, $isUseful), '~').'"[^>]*>'.$label.'</a>~', $html);
        }
    }

    public function testFirstEnglishEmailWithOneArticle(): void
    {
        $email = $this->email($this->user('en'), WeeklyDigest::KIND_FIRST, 1);
        $this->assertSame('1 article to read: Titre 1', $email->getSubject());
        $this->assertStringContainsString('Your first email', (string) $email->getTextBody());
        $this->assertStringContainsString('Stop the emails', (string) $email->getTextBody());
    }

    #[DataProvider('missingSummaries')]
    public function testAnArticleWithoutSummarySaysSo(string $locale, string $notice): void
    {
        self::bootKernel();
        $digest = new WeeklyDigest($this->user($locale), '2026-12-21');
        $digest->complete([['title' => 'Titre', 'url' => 'https://example.com/1', 'source' => 'Source', 'summary' => '']]);
        $email = self::getContainer()->get(DigestEmailFactory::class)->create($digest);
        foreach ([$email->getHtmlBody(), $email->getTextBody()] as $body) {
            $this->assertIsString($body);
            $this->assertStringContainsString($notice, html_entity_decode($body));
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function missingSummaries(): iterable
    {
        yield 'fr' => ['fr', 'Pas de résumé pour cet article.'];

        yield 'en' => ['en', 'No summary for this article.'];
    }

    #[DataProvider('senders')]
    public function testSenderMayCarryAName(string $setting, string $expected): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $factory = new DigestEmailFactory($container->get(Environment::class), $container->get(UnsubscribeLinkInterface::class), $container->get(RatingLinkInterface::class), $container->get(MailThemeHandler::class), 'https://app.example', $setting);
        $from = $factory->create(new WeeklyDigest($this->user('en'), '2026-12-21'))->getFrom();
        $this->assertSame([$expected], array_map(static fn (Address $address): string => $address->toString(), $from));
    }

    /** @return iterable<string, array{string, string}> */
    public static function senders(): iterable
    {
        yield 'bare address' => ['noreply@example.test', '"Signalist" <noreply@example.test>'];

        yield 'name and address' => ['My digest <hello@example.test>', '"My digest" <hello@example.test>'];
    }

    public function testArticleContentIsEscaped(): void
    {
        self::bootKernel();
        $digest = new WeeklyDigest($this->user('en'), '2026-12-21');
        $digest->complete([['title' => '<script>alert(1)</script>', 'url' => 'https://example.com/?a="><img src=x>', 'source' => '<b>S</b>', 'summary' => '<a href="https://evil.example">x</a>']]);
        $html = self::getContainer()->get(DigestEmailFactory::class)->create($digest)->getHtmlBody();
        $this->assertIsString($html);
        foreach (['<script', '<img', '<b>S', '<a href="https://evil'] as $markup) {
            $this->assertStringNotContainsString($markup, $html);
        }
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    private function user(string $locale): User
    {
        return new User()->setEmail('reader@example.test')->setPassword('hash')->setLocale($locale);
    }

    private function email(User $user, string $kind, int $articles): Email
    {
        self::bootKernel();
        $digest = new WeeklyDigest($user, '2026-12-21', $kind);
        $items = [];
        for ($i = 1; $i <= $articles; ++$i) {
            $items[] = ['title' => 'Titre '.$i, 'url' => 'https://example.com/'.$i, 'source' => 'Source', 'summary' => 'Résumé '.$i];
        }
        $digest->complete($items);

        return self::getContainer()->get(DigestEmailFactory::class)->create($digest);
    }
}
