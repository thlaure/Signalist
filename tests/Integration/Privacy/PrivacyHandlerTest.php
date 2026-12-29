<?php

declare(strict_types=1);

namespace App\Tests\Integration\Privacy;

use App\Domain\Billing\Exception\ActiveSubscriptionException;
use App\Domain\Privacy\Handler\PrivacyHandler;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Entity\Article;
use App\Entity\Bookmark;
use App\Entity\Category;
use App\Entity\ExternalAccount;
use App\Entity\Feed;
use App\Entity\Organization;
use App\Entity\OrganizationActivity;
use App\Entity\OrganizationInvitation;
use App\Entity\OrganizationMember;
use App\Entity\Subscription;
use App\Entity\User;
use App\Entity\UserConsent;
use App\Tests\Integration\DatabaseTestCase;

use const DATE_ATOM;

use DateTimeImmutable;

use const JSON_THROW_ON_ERROR;

use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class PrivacyHandlerTest extends DatabaseTestCase
{
    private function user(string $email): User
    {
        $user = new User()->setEmail($email)->setPassword('hash');
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function handler(bool $validPassword = true): PrivacyHandler
    {
        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->method('isPasswordValid')->willReturn($validPassword);

        return new PrivacyHandler($this->entityManager, new ConsentPolicy($this->entityManager), $hasher);
    }

    public function testConsentRequiresGrantAndHonorsWithdrawalAndRestriction(): void
    {
        $user = $this->user('owner@example.com');
        $handler = $this->handler();
        $policy = new ConsentPolicy($this->entityManager);
        $this->assertFalse($policy->allows($user, 'external_ai'));
        $handler->consent($user, 'external_ai', true);
        $this->assertTrue($policy->allows($user, 'external_ai'));
        $handler->consent($user, 'external_ai', false);
        $this->assertFalse($policy->allows($user, 'external_ai'));
        $handler->consent($user, 'external_ai', true);
        $handler->restrict($user, true);
        $this->assertFalse($policy->allows($user, 'external_ai'));
    }

    public function testPausedProfileStillShowsTheRecordedConsents(): void
    {
        $user = $this->user('owner@example.com');
        $handler = $this->handler();
        $handler->consent($user, 'external_ai', true);
        $handler->consent($user, 'newsletter', true);
        $handler->consent($user, 'newsletter', false);
        $handler->restrict($user, true);

        $profile = $handler->profile($user);
        $this->assertTrue($profile['processingRestricted']);
        $this->assertSame(['external_ai' => true, 'newsletter' => false], $profile['consent']);
        $this->assertFalse(new ConsentPolicy($this->entityManager)->allows($user, 'external_ai'));
    }

    public function testExportAndDeletionAreScopedAndExcludeCredentials(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');
        $account = new ExternalAccount($owner, 'x');
        $account->connected('private-ciphertext', new DateTimeImmutable('+1 hour'), 'remote-owner');
        $this->entityManager->persist($account);
        $accountId = $account->getId();
        $ids = [];
        foreach ([$owner, $other] as $user) {
            $category = new Category()->setName('News')->setSlug('news')->setOwner($user);
            $feed = new Feed()->setTitle('News')->setUrl('https://example.com/rss')->setCategory($category)->setOwner($user);
            $article = new Article()->setTitle($user->getEmail())->setGuid('guid')->setUrl('https://example.com/a')->setFeed($feed);
            $bookmark = new Bookmark()->setArticle($article)->setNotes('private note');
            foreach ([$category, $feed, $article, $bookmark] as $entity) {
                $this->entityManager->persist($entity);
            }
            $ids[] = $article->getId();
        }
        $this->entityManager->flush();
        $this->entityManager->clear();
        $owner = $this->entityManager->find(User::class, $owner->getId());
        $this->assertInstanceOf(User::class, $owner);
        $handler = $this->handler();
        $json = json_encode($handler->export($owner), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('other@example.com', $json);
        $this->assertStringNotContainsString('password', $json);
        $this->assertStringNotContainsString('private-ciphertext', $json);
        $this->assertStringContainsString('private note', $json);
        $owner->setReadingGoal('Trams');
        $handler->delete($owner, 'confirmed');
        $this->entityManager->clear();
        $this->assertNull($this->entityManager->find(Article::class, $ids[0]));
        $this->assertNull($this->entityManager->find(ExternalAccount::class, $accountId));
        $this->assertInstanceOf(Article::class, $this->entityManager->find(Article::class, $ids[1]));
        $deleted = $this->entityManager->find(User::class, $owner->getId());
        $this->assertInstanceOf(User::class, $deleted);
        $this->assertTrue($deleted->isDeleted());
        $this->assertNull($deleted->getReadingGoal());
        $this->assertStringNotContainsString('owner@example.com', $deleted->getEmail());
    }

    public function testTheExportCoversTheWholeAccount(): void
    {
        $user = $this->user('owner@example.com');
        $handler = $this->handler();
        $handler->consent($user, 'newsletter', true);
        $team = new Organization('Les Devs');
        $subscription = new Subscription($user);
        $subscription->setCustomerId('cus_1');
        foreach ([$team, new OrganizationMember($team, $user, 'admin'), new OrganizationInvitation($team, 'guest@example.com', 'reader', $user), new OrganizationInvitation($team, 'owner@example.com', 'reader'), new OrganizationActivity($team, $user, 'created'), $subscription] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
        $this->entityManager->getConnection()->executeStatement("UPDATE \"user\" SET inactivity_warned_at = '2026-12-01'");
        $this->entityManager->refresh($user);

        $export = $handler->export($user);
        $this->assertIsArray($export['account']);
        $this->assertSame($user->getInactivityWarnedAt()?->format(DATE_ATOM), $export['account']['inactivityWarnedAt'] ?? null);
        $this->assertNotNull($export['account']['inactivityWarnedAt'] ?? null);
        $this->assertSame([['status' => 'inactive', 'customerId' => 'cus_1']], $export['subscription']);
        foreach (['account' => 5, 'workspaceMemberships' => 1, 'invitationsSent' => 1, 'invitationsReceived' => 1, 'teamActivity' => 1] as $key => $count) {
            $this->assertIsArray($export[$key]);
            $this->assertCount($count, $export[$key], $key);
        }
        $this->assertIsArray($export['consentHistory']);
        $this->assertSame([UserConsent::TEXT_VERSION], array_column($export['consentHistory'], 'textVersion'));
    }

    public function testAnAccountThatCanStillBeChargedIsNotDeleted(): void
    {
        $user = $this->user('owner@example.com');
        $subscription = new Subscription($user);
        $subscription->apply('past_due', 'team', null);
        $this->entityManager->persist($subscription);
        $this->entityManager->flush();

        $this->expectException(ActiveSubscriptionException::class);
        $this->handler()->delete($user, 'confirmed');
    }

    public function testWrongPasswordDoesNotDeleteAccount(): void
    {
        $user = $this->user('owner@example.com');
        $this->expectException(AccessDeniedException::class);
        $this->handler(false)->delete($user, 'wrong');
    }
}
