<?php

declare(strict_types=1);

namespace App\Tests\Integration\Digest;

use App\Domain\Digest\DTO\MailThemeInput;
use App\Domain\Digest\Handler\MailThemeHandler;
use App\Domain\Digest\Service\DigestEmailFactory;
use App\Domain\Privacy\Handler\PrivacyHandler;
use App\Entity\MailTheme;
use App\Entity\Organization;
use App\Entity\OrganizationMember;
use App\Entity\User;
use App\Entity\WeeklyDigest;
use App\Tests\Integration\DatabaseTestCase;
use DateTimeImmutable;

use const PASSWORD_BCRYPT;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class MailThemeTest extends DatabaseTestCase
{
    private const string LOGO = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private User $user;

    private MailThemeHandler $themes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->user('reader@example.test');
        $this->themes = self::getContainer()->get(MailThemeHandler::class);
    }

    public function testEachPersonAndEachTeamHasItsOwnLook(): void
    {
        $team = $this->team('Les Devs', $this->user);
        $this->themes->save($this->user, new MailThemeInput('#047857', 'band', ' Atelier Nord '));
        $this->themes->save($this->user, new MailThemeInput('#B91C1C', 'cards', 'Les Devs & Co', self::LOGO), $team);

        $own = (string) $this->email()->getHtmlBody();
        $this->assertStringContainsString('Atelier Nord', $own);
        $this->assertStringContainsString('#047857', $own);
        $this->assertStringNotContainsString('#b91c1c', $own);

        $shared = $this->email($team);
        $this->assertStringContainsString('Les Devs &amp; Co', (string) $shared->getHtmlBody());
        $this->assertStringContainsString("Les Devs & Co\n", html_entity_decode((string) $shared->getTextBody()));
        $this->assertStringContainsString('#b91c1c', (string) $shared->getHtmlBody());
        // The logo travels with the email.
        $this->assertStringContainsString('src="cid:logo"', (string) $shared->getHtmlBody());
        $this->assertCount(1, $shared->getAttachments());
        $this->assertStringContainsString('Content-Type: image/png', $shared->toString());
        $this->assertStringContainsString('Content-Disposition: inline', $shared->toString());
    }

    public function testOneLookCanGoToAllTheTeamsSomeoneManages(): void
    {
        $first = $this->team('Un', $this->user);
        $second = $this->team('Deux', $this->user);
        $other = $this->team('Trois', $this->user('admin@example.test'));
        $this->save(new OrganizationMember($other, $this->user, 'curator'));

        $this->themes->save($this->user, new MailThemeInput('#047857', 'band', 'Atelier', everyTeam: true), $first);

        $this->assertSame('band', $this->themes->get($this->user, $second)->getStyle());
        $this->assertSame('simple', $this->themes->get($this->user, $other)->getStyle());
        $this->assertSame('simple', $this->themes->get($this->user)->getStyle());
    }

    public function testSavingTwiceKeepsOneLookAndResetForgetsIt(): void
    {
        $this->themes->save($this->user, new MailThemeInput('#047857', 'band'));
        $this->themes->save($this->user, new MailThemeInput('#1d4ed8', 'cards'));
        $this->assertSame(1, $this->entityManager->getRepository(MailTheme::class)->count([]));
        $this->themes->reset($this->user);
        $this->assertSame(MailTheme::DEFAULT_COLOR, $this->themes->get($this->user)->getColor());
    }

    public function testThePreviewSavesNothingAndEscapesTheName(): void
    {
        $theme = new MailTheme()->change('#047857', 'band', '<script>x</script>', self::LOGO);
        $html = self::getContainer()->get(DigestEmailFactory::class)->preview($this->user, $theme);
        $this->assertStringContainsString('src="'.self::LOGO.'"', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertSame(0, $this->entityManager->getRepository(MailTheme::class)->count([]));
    }

    #[DataProvider('refused')]
    public function testUnsafeValuesAreRefused(MailThemeInput $input): void
    {
        $this->assertNotCount(0, self::getContainer()->get(ValidatorInterface::class)->validate($input));
    }

    /** @return iterable<string, array{MailThemeInput}> */
    public static function refused(): iterable
    {
        yield 'style injection' => [new MailThemeInput('#fff;background:url(x)', 'simple')];

        yield 'short color' => [new MailThemeInput('#fff', 'simple')];

        yield 'color with a line' => [new MailThemeInput("#ffffff\n", 'simple')];

        yield 'unknown style' => [new MailThemeInput('#ffffff', 'other')];

        yield 'link in the name' => [new MailThemeInput('#ffffff', 'simple', 'www.evil.example')];

        yield 'remote logo' => [new MailThemeInput('#ffffff', 'simple', '', 'https://evil.example/pixel.png')];

        yield 'svg logo' => [new MailThemeInput('#ffffff', 'simple', '', 'data:image/svg+xml;base64,PHN2Zy8+')];

        yield 'not an image' => [new MailThemeInput('#ffffff', 'simple', '', 'data:image/png;base64,PHN2Zy8+')];

        yield 'wrong type' => [new MailThemeInput('#ffffff', 'simple', '', str_replace('png', 'jpeg', self::LOGO))];
    }

    public function testAValidLookIsAccepted(): void
    {
        $this->assertCount(0, self::getContainer()->get(ValidatorInterface::class)->validate(new MailThemeInput('#A1b2C3', 'cards', 'Node.js Paris', self::LOGO)));
    }

    public function testTheLookIsExportedAndErasedWithTheAccount(): void
    {
        $this->themes->save($this->user, new MailThemeInput('#047857', 'band', 'Atelier'));
        $privacy = self::getContainer()->get(PrivacyHandler::class);
        $exported = $privacy->export($this->user)['mailTheme'] ?? null;
        $this->assertSame([['color' => '#047857', 'style' => 'band', 'name' => 'Atelier', 'logo' => null]], $exported);
        $this->user->setPassword(password_hash('motdepasse1', PASSWORD_BCRYPT, ['cost' => 4]));
        $privacy->delete($this->user, 'motdepasse1');
        $this->assertSame(0, $this->entityManager->getRepository(MailTheme::class)->count([]));
    }

    private function email(?Organization $team = null): Email
    {
        $digest = new WeeklyDigest($this->user, '2026-12-21', WeeklyDigest::KIND_WEEKLY, $team);
        $digest->complete([['title' => 'Titre', 'url' => 'https://example.com/1', 'source' => 'Source', 'summary' => 'Résumé']]);

        return self::getContainer()->get(DigestEmailFactory::class)->create($digest);
    }

    private function team(string $name, User $admin): Organization
    {
        $team = new Organization($name);
        $this->save($team, new OrganizationMember($team, $admin, 'admin'));

        return $team;
    }

    private function user(string $email): User
    {
        $user = new User()->setEmail($email)->setPassword('hash')->setEmailVerifiedAt(new DateTimeImmutable());
        $this->save($user);

        return $user;
    }

    private function save(object ...$entities): void
    {
        array_walk($entities, fn (object $entity) => $this->entityManager->persist($entity));
        $this->entityManager->flush();
    }
}
