<?php

declare(strict_types=1);

namespace App\Tests\Integration\Digest;

use App\Domain\Digest\Port\RatingLinkInterface;
use App\Entity\Category;
use App\Entity\Feed;
use App\Entity\Organization;
use App\Entity\OrganizationMember;
use App\Entity\Subscription;
use App\Entity\User;
use App\Entity\WeeklyDigest;
use App\Infrastructure\EventListener\MvpScopeListener;
use App\Tests\Integration\DatabaseTestCase;

use function array_slice;
use function count;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

use function is_array;
use function is_string;

use const JSON_THROW_ON_ERROR;

use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;

use const PHP_URL_QUERY;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\KernelInterface;

final class MvpApiTest extends DatabaseTestCase
{
    private KernelBrowser $client;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = new User()->setEmail('mvp@example.test')->setPassword('hash')->setEmailVerifiedAt(new DateTimeImmutable());
        $this->entityManager->persist($this->owner);
        $this->entityManager->flush();
        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $this->client = new KernelBrowser(self::$kernel);
        $this->client->disableReboot();
        $this->client->setServerParameter('HTTP_AUTHORIZATION', 'Bearer '.self::getContainer()->get(JWTTokenManagerInterface::class)->create($this->owner));
        self::getContainer()->get(EventDispatcherInterface::class)->addListener('kernel.request', new MvpScopeListener(true)->request(...), 240);
    }

    public function testRssSourceLifecycleAndQuotaAreEnforcedByApi(): void
    {
        $this->api('GET', '/user/profile', null, 200);
        $this->api('POST', '/user/consent', ['purpose' => 'newsletter', 'granted' => true], 204);
        $source = $this->api('POST', '/sources', ['url' => 'https://1.1.1.1/rss'], 201);
        $this->assertIsString($source['id']);
        $this->assertArrayHasKey('errorCode', $source);
        $this->assertNull($source['errorCode']);
        $this->api('POST', '/sources', ['url' => 'https://1.1.1.1/rss'], 409);
        $this->api('POST', '/sources', ['url' => 'http://127.0.0.1/private'], 422);
        $refusal = $this->api('POST', '/sources', ['url' => 'not-a-url'], 422);
        $this->assertIsArray($refusal['errors']);
        $this->assertSame(['url'], array_unique(array_column($refusal['errors'], 'field')), 'The app shows the refusal under its field.');
        for ($i = 2; $i <= 10; ++$i) {
            $this->api('POST', '/sources', ['url' => 'https://1.1.1.1/rss'.$i], 201);
        }
        $this->api('POST', '/sources', ['url' => 'https://1.1.1.1/rss11'], 402);
        $sources = $this->api('GET', '/sources', null, 200);
        $this->assertIsArray($sources['items']);
        $this->assertCount(10, $sources['items']);
        $this->assertSame([10, false, false], [$sources['limit'], $sources['canAdd'], $sources['canUpgrade']], 'No plan can be bought without payment keys.');
        $this->api('DELETE', '/sources/'.$source['id'], null, 204);
        $this->api('DELETE', '/sources/'.$source['id'], null, 404);
        $sources = $this->api('GET', '/sources', null, 200);
        $this->assertSame([true, true], [$sources['canAdd'], $sources['canActivate']]);
    }

    public function testAFullListStillLetsAPausedSourceBeActivated(): void
    {
        $category = new Category()->setOwner($this->owner)->setName('Sources')->setSlug('digest-sources');
        $this->entityManager->persist($category);
        foreach (range(1, 20) as $number) {
            $feed = new Feed()->setOwner($this->owner)->setCategory($category)->setTitle("Site {$number}")->setUrl("https://example.test/{$number}");
            $feed->setStatus($number < 3 ? Feed::STATUS_ACTIVE : Feed::STATUS_PAUSED);
            $this->entityManager->persist($feed);
        }
        $this->entityManager->flush();

        $sources = $this->api('GET', '/sources', null, 200);
        $this->assertSame([false, true], [$sources['canAdd'], $sources['canActivate']]);
    }

    public function testReadMarksBelongToTheirReaderAndFollowThem(): void
    {
        $other = new User()->setEmail('other@example.test')->setPassword('hash');
        $digest = new WeeklyDigest($this->owner, '2026-10-12');
        $foreign = new WeeklyDigest($other, '2026-10-12');
        foreach ([$digest, $foreign] as $edition) {
            $edition->complete([$this->article('a'), $this->article('b')]);
        }
        foreach ([$other, $digest, $foreign] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
        $path = '/digests/'.$digest->getId()->toRfc4122();
        $this->assertSame([false, false], $this->readMarks($path));

        $this->api('PUT', $path.'/read', ['isRead' => true, 'url' => 'https://example.com/a'], 204);
        $this->api('PUT', $path.'/read', ['isRead' => true, 'url' => 'https://example.com/a'], 204);
        $this->assertSame([true, false], $this->readMarks($path));
        $this->api('PUT', $path.'/read', ['isRead' => true], 204);
        $this->assertSame([true, true], $this->readMarks($path));
        $this->api('PUT', $path.'/read', ['isRead' => false, 'url' => 'https://example.com/a'], 204);
        $this->assertSame([false, true], $this->readMarks($path));

        $this->api('PUT', '/digests/'.$foreign->getId()->toRfc4122().'/read', ['isRead' => true], 404);
        $this->api('PUT', $path.'/read', [], 422);
    }

    public function testAnArticleIsRatedInTheAppAndFromTheEmail(): void
    {
        $other = new User()->setEmail('other@example.test')->setPassword('hash');
        $digest = new WeeklyDigest($this->owner, '2026-10-12');
        $foreign = new WeeklyDigest($other, '2026-10-12');
        foreach ([$digest, $foreign] as $edition) {
            $edition->complete([$this->article('a'), $this->article('b')]);
        }
        foreach ([$other, $digest, $foreign] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
        $path = '/digests/'.$digest->getId()->toRfc4122();

        $this->api('PUT', $path.'/rating', ['url' => 'https://example.com/a', 'isUseful' => true], 204);
        $this->assertSame([true, null], $this->marks($path, 'isUseful'));
        $this->assertSame([true, false], $this->marks($path, 'isRead'), 'Only a read article gets an opinion.');
        $this->api('PUT', $path.'/rating', ['url' => 'https://example.com/a', 'isUseful' => null], 204);
        $this->assertSame([null, null], $this->marks($path, 'isUseful'));
        $this->api('PUT', $path.'/rating', ['url' => ''], 422);
        $this->api('PUT', '/digests/'.$foreign->getId()->toRfc4122().'/rating', ['url' => 'https://example.com/a', 'isUseful' => true], 404);

        parse_str((string) parse_url(self::getContainer()->get(RatingLinkInterface::class)->url($digest, 1, false), PHP_URL_QUERY), $link);
        $body = ['digest' => $link['digest'], 'article' => 1, 'isUseful' => false, 'signature' => $link['signature']];
        $this->client->setServerParameter('HTTP_AUTHORIZATION', '');
        $this->api('POST', '/article-rating', $body, 204);
        $this->api('POST', '/article-rating', ['article' => 0] + $body, 400);
        $this->api('POST', '/article-rating', ['digest' => $foreign->getId()->toRfc4122()] + $body, 400);
        $this->api('POST', '/article-rating', ['signature' => 'wrong'] + $body, 400);
        $this->signIn('mvp@example.test');
        $this->assertSame([null, false], $this->marks($path, 'isUseful'));
    }

    public function testEachPersonAndEachTeamChoosesWhenTheEmailLeaves(): void
    {
        $schedule = ['day' => 5, 'hour' => 18, 'timezone' => 'America/New_York'];
        $this->api('PUT', '/user/mail-schedule', $schedule, 204);
        $saved = $this->api('GET', '/user/profile', null, 200)['schedule'];
        $this->assertIsArray($saved);
        $this->assertSame($schedule, array_slice($saved, 0, 3));
        $this->assertIsString($saved['nextRunAt']);
        $this->assertSame('5 18', new DateTimeImmutable($saved['nextRunAt'])->setTimezone(new DateTimeZone('America/New_York'))->format('N G'));
        foreach ([['day' => 8], ['hour' => 24], ['timezone' => 'Mars/Base']] as $mistake) {
            $this->api('PUT', '/user/mail-schedule', $mistake + $schedule, 422);
        }

        $team = $this->api('POST', '/organizations', ['name' => 'Les Devs'], 201);
        $id = is_string($team['id']) ? $team['id'] : '';
        $this->api('PUT', '/organizations/'.$id.'/mail-schedule', ['day' => 2] + $schedule, 204);
        $saved = $this->api('GET', '/organizations/'.$id, null, 200)['schedule'];
        $this->assertIsArray($saved);
        $this->assertSame(2, $saved['day']);
        $bob = $this->signIn('bob@example.test');
        $this->api('PUT', '/organizations/'.$id.'/mail-schedule', $schedule, 404);
        $organization = $this->entityManager->find(Organization::class, $id);
        $this->assertInstanceOf(Organization::class, $organization);
        $this->entityManager->persist(new OrganizationMember($organization, $this->reload($bob), 'curator'));
        $this->entityManager->flush();
        $this->api('PUT', '/organizations/'.$id.'/mail-schedule', $schedule, 403);
    }

    public function testEachPersonAndEachTeamSaysWhatTheyLookFor(): void
    {
        $this->assertNull($this->api('GET', '/user/profile', null, 200)['readingGoal']);
        $this->api('PUT', '/user/reading-goal', ['goal' => ' Security flaws '], 204);
        $this->assertSame('Security flaws', $this->api('GET', '/user/profile', null, 200)['readingGoal']);
        $this->api('PUT', '/user/reading-goal', ['goal' => str_repeat('a', 301)], 422);
        $this->api('PUT', '/user/reading-goal', ['goal' => ' '], 204);
        $this->assertNull($this->api('GET', '/user/profile', null, 200)['readingGoal']);

        $team = $this->api('POST', '/organizations', ['name' => 'Les Devs'], 201);
        $id = is_string($team['id']) ? $team['id'] : '';
        $this->api('PUT', '/organizations/'.$id.'/reading-goal', ['goal' => 'New versions'], 204);
        $this->assertSame('New versions', $this->api('GET', '/organizations/'.$id, null, 200)['readingGoal']);
        $bob = $this->signIn('bob@example.test');
        $this->api('PUT', '/organizations/'.$id.'/reading-goal', ['goal' => 'Mine'], 404);
        $organization = $this->entityManager->find(Organization::class, $id);
        $this->assertInstanceOf(Organization::class, $organization);
        $this->entityManager->persist(new OrganizationMember($organization, $this->reload($bob), 'curator'));
        $this->entityManager->flush();
        $this->api('PUT', '/organizations/'.$id.'/reading-goal', ['goal' => 'Mine'], 403);
    }

    public function testTheArticlesLeftOutAreShownToTheirReaderOnly(): void
    {
        $other = new User()->setEmail('other@example.test')->setPassword('hash');
        $discarded = [['title' => 'Left out', 'url' => 'https://example.com/left', 'source' => 'RSS']];
        $digests = [new WeeklyDigest($this->owner, '2026-10-12'), new WeeklyDigest($other, '2026-10-12')];
        $this->entityManager->persist($other);
        foreach ($digests as $digest) {
            $digest->complete([$this->article('a')], $discarded);
            $this->entityManager->persist($digest);
        }
        $this->entityManager->flush();
        [$own, $foreign] = array_map(static fn (WeeklyDigest $digest): string => '/digests/'.$digest->getId()->toRfc4122(), $digests);

        $this->assertSame(1, $this->api('GET', $own, null, 200)['discardedCount']);
        $this->assertSame($discarded, $this->api('GET', $own.'/discarded', null, 200));
        $this->api('GET', $foreign.'/discarded', null, 404);
    }

    public function testTheReadingPageSaysWhichStepIsMissing(): void
    {
        $this->assertSame(['todo', 'source'], $this->setupStep());
        $source = $this->api('POST', '/sources', ['url' => 'https://1.1.1.1/rss'], 201);
        $this->assertSame(['waiting', 'consent'], $this->setupStep());
        $this->api('POST', '/user/consent', ['purpose' => 'newsletter', 'granted' => true], 204);
        $this->assertNull($this->api('GET', '/digests', null, 200)['nextRunAt'], 'No email comes without both consents.');
        $this->api('POST', '/user/consent', ['purpose' => 'external_ai', 'granted' => true], 204);
        $this->assertSame(['waiting', 'reading'], $this->setupStep());
        $this->assertIsString($this->api('GET', '/digests', null, 200)['nextRunAt']);

        $feed = $this->entityManager->find(Feed::class, $source['id']);
        $this->assertInstanceOf(Feed::class, $feed);
        $feed->setLastFetchedAt(new DateTimeImmutable());
        $this->entityManager->flush();
        $this->assertSame(['done', null], $this->setupStep());

        $digest = new WeeklyDigest($this->reload($this->owner), '2026-10-12');
        $digest->complete([$this->article('a')]);
        $digest->sent();
        $this->entityManager->persist($digest);
        $this->entityManager->flush();
        $this->assertNull($this->api('GET', '/digests', null, 200)['setup'], 'The steps are over once there is something to read.');
    }

    public function testTheEmailsOfATeamAreOnItsPageUntilOneLeaves(): void
    {
        $team = $this->api('POST', '/organizations', ['name' => 'Les Devs'], 201);
        $id = is_string($team['id']) ? $team['id'] : '';
        $this->assertSame([true, true], [$team['canManage'], $team['canEdit']]);
        $digest = new WeeklyDigest($this->reload($this->owner), '2026-10-12', organization: $this->entityManager->find(Organization::class, $id));
        $digest->complete([$this->article('a')]);
        $this->entityManager->persist($digest);
        $this->entityManager->flush();

        $this->assertSame([0, 0], $this->countDigests());
        $items = $this->api('GET', '/organizations/'.$id.'/digests', null, 200)['items'];
        $this->assertIsArray($items);
        $this->assertCount(1, $items);

        $bob = $this->signIn('bob@example.test');
        $this->api('GET', '/organizations/'.$id.'/digests', null, 404);
        $organization = $this->entityManager->find(Organization::class, $id);
        $this->assertInstanceOf(Organization::class, $organization);
        $this->entityManager->persist(new OrganizationMember($organization, $this->reload($bob), 'admin'));
        $this->entityManager->flush();
        $this->signIn('mvp@example.test');
        $this->api('POST', '/organizations/'.$id.'/leave', null, 204);
        $this->entityManager->clear();
        $this->assertSame([0, 1], $this->countDigests());
    }

    public function testHistoryIsImmutableAndCannotBeReadByAnotherUser(): void
    {
        $other = new User()->setEmail('other@example.test')->setPassword('hash');
        $digest = new WeeklyDigest($this->owner, '2026-10-12');
        $digest->complete([['title' => 'Source title', 'url' => 'https://example.com/article', 'source' => 'RSS', 'summary' => 'Summary.']]);
        $foreign = new WeeklyDigest($other, '2026-10-12');
        foreach ([$other, $digest, $foreign] as $entity) {
            $this->entityManager->persist($entity);
        } $this->entityManager->flush();
        $list = $this->api('GET', '/digests', null, 200);
        $this->assertIsArray($list['items']);
        $this->assertCount(1, $list['items']);
        $this->api('GET', '/digests/'.$digest->getId()->toRfc4122(), null, 200);
        $this->api('GET', '/digests/'.$foreign->getId()->toRfc4122(), null, 404);
        $this->api('POST', '/digests', [], 405);
        $this->api('GET', '/digests/invalid', null, 404);
        $export = $this->api('GET', '/user/data-export', null, 200);
        $this->assertIsArray($export['digests']);
        $this->assertCount(1, $export['digests']);
    }

    public function testLegacyEndpointsAndOrganizationBillingAreUnavailable(): void
    {
        foreach (['/workspaces', '/organizations/x/articles', '/organizations/x/bookmarks', '/organizations/x/feeds', '/organizations/x/activity', '/connections', '/social-recaps', '/newsletters', '/feeds', '/articles', '/search', '/spotlight'] as $path) {
            $this->api('GET', $path, null, 404);
        }
        $this->api('GET', '/billing?organizationId=anything', null, 404);
        $this->api('POST', '/billing/links', ['kind' => 'checkout', 'organizationId' => 'anything'], 404);
        $this->api('POST', '/billing/checkout', [], 503);
        $this->api('POST', '/billing/portal', [], 503);
        $billing = $this->api('GET', '/billing', null, 200);
        $this->assertSame(['free' => 10, 'paid' => 20], $billing['offers']);
    }

    public function testSelectionCannotIncludeAnotherUsersSource(): void
    {
        $source = $this->api('POST', '/sources', ['url' => 'https://1.1.1.1/rss'], 201);
        $this->api('PUT', '/sources/selection', ['ids' => ['00000000-0000-7000-8000-000000000001']], 404);
        $this->api('PUT', '/sources/selection', ['ids' => [$source['id']]], 204);
        $this->api('PUT', '/sources/selection', ['ids' => [$source['id'], $source['id']]], 422);
    }

    public function testPaidQuotaAndCancellationPreserveSourcesAndHistory(): void
    {
        $subscription = new Subscription($this->owner);
        $subscription->apply('active', 'team', new DateTimeImmutable('+1 month'));
        $this->entityManager->persist($subscription);
        $this->entityManager->flush();
        for ($i = 0; $i < 20; ++$i) {
            $this->api('POST', '/sources', ['url' => 'https://1.1.1.1/rss'.$i], 201);
        }
        $this->api('POST', '/sources', ['url' => 'https://1.1.1.1/overflow'], 402);
        // A rejected transaction resets Doctrine for the next request. Resolve its current manager.
        $manager = self::getContainer()->get(ManagerRegistry::class)->resetManager();
        $this->assertInstanceOf(EntityManagerInterface::class, $manager);
        $this->entityManager = $manager;
        $subscription = $this->entityManager->find(Subscription::class, $subscription->getId());
        $this->assertInstanceOf(Subscription::class, $subscription);
        $subscription->apply('inactive', 'free', null);
        $this->entityManager->flush();
        $sources = $this->api('GET', '/sources', null, 200);
        $this->assertSame(10, $sources['limit']);
        $this->assertTrue($sources['selectionRequired']);
        $this->assertIsArray($sources['items']);
        $this->assertCount(20, $sources['items']);
        $ids = array_column($sources['items'], 'id');
        $this->api('PUT', '/sources/selection', ['ids' => array_slice($ids, 17)], 204);
        $sources = $this->api('GET', '/sources', null, 200);
        $this->assertFalse($sources['selectionRequired']);
        $this->assertIsArray($sources['items']);
        $this->assertCount(20, $sources['items'], 'Unselected sources are paused, not lost.');
    }

    public function testPausingSourcesDoesNotAllowAnUnlimitedNumberOfThem(): void
    {
        for ($i = 0; $i < 20; ++$i) {
            $this->api('POST', '/sources', ['url' => 'https://1.1.1.1/rss'.$i], 201);
            $this->api('PUT', '/sources/selection', ['ids' => []], 204);
        }
        $this->api('POST', '/sources', ['url' => 'https://1.1.1.1/overflow'], 402);
    }

    public function testATeamIsOpenToItsMembersOnly(): void
    {
        $this->owner->setDisplayName('Ana');
        $this->entityManager->flush();
        $team = $this->api('POST', '/organizations', ['name' => 'Les Devs'], 201);
        $path = '/organizations/'.(is_string($team['id']) ? $team['id'] : '');
        $this->api('POST', '/organizations', ['name' => 'Gagne http://evil.test'], 422);
        $this->api('POST', '/organizations', ['name' => 'Gagne sur www.evil.test'], 422);
        $source = $this->api('POST', $path.'/sources', ['url' => 'https://1.1.1.1/team'], 201);
        $this->api('POST', $path.'/sources', ['url' => 'https://1.1.1.1/team'], 409);
        $this->assertSame([], $this->api('GET', '/sources', null, 200)['items'], 'Team sources stay out of the personal ones.');
        $this->api('DELETE', '/sources/'.(is_string($source['id']) ? $source['id'] : ''), null, 404);
        $this->assertSame('source-not-read-yet', $this->api('GET', $path.'/digests/first', null, 200)['reason']);

        $invitation = $this->api('POST', $path.'/invitations', ['email' => 'Guest@example.test', 'role' => 'reader'], 201);
        $again = $this->api('POST', $path.'/invitations', ['email' => 'guest@example.test', 'role' => 'reader'], 201);
        $this->assertNotSame($invitation['id'], $again['id']);
        $details = $this->api('GET', $path, null, 200);
        $this->assertIsArray($details['invitations']);
        $this->assertCount(1, $details['invitations'], 'A new invitation replaces the previous one.');

        $guest = $this->signIn('guest@example.test');
        $this->api('GET', $path, null, 404);
        $this->api('GET', $path.'/sources', null, 404);
        $this->assertSame([['id' => $again['id'], 'team' => 'Les Devs', 'invitedBy' => 'Ana']], $this->api('GET', '/organizations/invitations', null, 200));
        $this->api('POST', '/organizations/invitations/'.(is_string($again['id']) ? $again['id'] : '').'/accept?signature=wrong', null, 403);
        $this->api('POST', '/organizations/invitations/'.(is_string($again['id']) ? $again['id'] : '').'/accept', null, 200);
        $this->api('GET', $path.'/sources', null, 200);
        $this->api('POST', $path.'/sources', ['url' => 'https://1.1.1.1/other'], 403);
        $this->api('DELETE', $path.'/sources/'.(is_string($source['id']) ? $source['id'] : ''), null, 403);
        $this->api('POST', $path.'/digests/first', null, 403);
        $this->api('POST', $path.'/invitations', ['email' => 'x@example.test'], 403);
        $members = $this->api('GET', $path, null, 200)['members'];
        $this->assertIsArray($members);
        $this->assertSame([null, null], array_column($members, 'email'), 'Only administrators see addresses.');
        $this->api('POST', $path.'/leave', null, 204);
        $this->api('GET', $path, null, 404);
        $this->assertTrue($guest->isEmailVerified());

        $this->signIn('mvp@example.test');
        $this->api('POST', $path.'/leave', null, 204);
        $this->api('GET', $path, null, 404);
    }

    public function testAnUnverifiedAccountCannotReachTheInvitationOfItsAddress(): void
    {
        $team = $this->api('POST', '/organizations', ['name' => 'Les Devs'], 201);
        $invitation = $this->api('POST', '/organizations/'.(is_string($team['id']) ? $team['id'] : '').'/invitations', ['email' => 'guest@example.test'], 201);
        $this->signIn('guest@example.test', false);
        $this->api('GET', '/organizations/invitations', null, 401);
        $this->api('POST', '/organizations/invitations/'.(is_string($invitation['id']) ? $invitation['id'] : '').'/accept', null, 401);
    }

    public function testFreeTeamsHaveFivePlacesAndOnePersonManagesThree(): void
    {
        $team = $this->api('POST', '/organizations', ['name' => 'One'], 201);
        $path = '/organizations/'.(is_string($team['id']) ? $team['id'] : '');
        for ($i = 0; $i < 4; ++$i) {
            $this->api('POST', $path.'/invitations', ['email' => 'guest'.$i.'@example.test'], 201);
        }
        $this->api('POST', $path.'/invitations', ['email' => 'guest4@example.test'], 402);
        $details = $this->api('GET', $path, null, 200);
        $this->assertSame([5, 5, false], [$details['memberLimit'], $details['placesTaken'], $details['canInvite']]);
        $this->api('POST', '/organizations', ['name' => 'Two'], 201);
        $this->api('POST', '/organizations', ['name' => 'Three'], 201);
        $this->api('POST', '/organizations', ['name' => 'Four'], 402);
    }

    /** @return array{title: string, url: string, source: string, summary: string} */
    private function article(string $slug): array
    {
        return ['title' => 'Title '.$slug, 'url' => 'https://example.com/'.$slug, 'source' => 'RSS', 'summary' => 'Summary.'];
    }

    /** @return list<mixed> */
    private function readMarks(string $path): array
    {
        return $this->marks($path, 'isRead');
    }

    /** @return list<mixed> */
    private function marks(string $path, string $mark): array
    {
        $items = $this->api('GET', $path, null, 200)['items'];
        $this->assertIsArray($items);

        return array_column($items, $mark);
    }

    /** @return array{mixed, mixed} the state of the sources, then what blocks the first email */
    private function setupStep(): array
    {
        $setup = $this->api('GET', '/digests', null, 200)['setup'];
        $this->assertIsArray($setup);
        $this->assertSame(null === $setup['blocker'], $setup['canRequest']);

        return [$setup['sources'], $setup['blocker']];
    }

    /** @return array{int, int} own emails, then those of the teams one has left */
    private function countDigests(): array
    {
        $page = $this->api('GET', '/digests', null, 200);
        $this->assertIsArray($page['items']);
        $this->assertIsArray($page['former']);

        return [count($page['items']), count($page['former'])];
    }

    /** Doctrine forgets its entities between two requests. */
    private function reload(User $user): User
    {
        $known = $this->entityManager->find(User::class, $user->getId());
        $this->assertInstanceOf(User::class, $known);

        return $known;
    }

    private function signIn(string $email, bool $isVerified = true): User
    {
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email]);

        if (!$user instanceof User) {
            $user = new User()->setEmail($email)->setPassword('hash')->setEmailVerifiedAt($isVerified ? new DateTimeImmutable() : null);
            $this->entityManager->persist($user);
            $this->entityManager->flush();
        }
        $this->client->setServerParameter('HTTP_AUTHORIZATION', 'Bearer '.self::getContainer()->get(JWTTokenManagerInterface::class)->create($user));

        return $user;
    }

    /** @param array<string, mixed>|null $body
     * @return array<string|int, mixed>
     */
    private function api(string $method, string $path, ?array $body, int $status): array
    {
        $this->client->request($method, '/api/v1'.$path, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: null === $body ? null : json_encode($body, JSON_THROW_ON_ERROR));
        $response = $this->client->getResponse();
        $this->assertSame($status, $response->getStatusCode(), $response->getContent() ?: '');
        $data = json_decode($response->getContent() ?: '{}', true);

        return is_array($data) ? $data : [];
    }
}
