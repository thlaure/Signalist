<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\EventListener;

use App\Domain\Digest\Message\GenerateWeeklyDigestMessage;
use App\Domain\Newsletter\Message\GenerateNewsletterMessage;
use App\Infrastructure\EventListener\MvpScopeListener;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;

final class MvpScopeListenerTest extends TestCase
{
    public function testOldQueuedNewslettersAreDisabledAndDigestsRemainEnabled(): void
    {
        $listener = new MvpScopeListener(true);
        $legacy = new WorkerMessageReceivedEvent(new Envelope(new GenerateNewsletterMessage('legacy')), 'async');
        $digest = new WorkerMessageReceivedEvent(new Envelope(new GenerateWeeklyDigestMessage('new')), 'async');
        $listener->received($legacy);
        $listener->received($digest);
        $this->assertFalse($legacy->shouldHandle());
        $this->assertTrue($digest->shouldHandle());
    }

    public function testOnlyTheExactUnsubscribePathIsOpenInMvpMode(): void
    {
        $kernel = $this->createMock(HttpKernelInterface::class);
        $open = new RequestEvent($kernel, Request::create('/api/v1/unsubscribe?userId=a', Request::METHOD_POST), HttpKernelInterface::MAIN_REQUEST);
        new MvpScopeListener(true)->request($open);
        $this->assertFalse($open->hasResponse());

        $closed = new RequestEvent($kernel, Request::create('/api/v1/unsubscribe/other', Request::METHOD_POST), HttpKernelInterface::MAIN_REQUEST);
        $this->expectException(NotFoundHttpException::class);
        new MvpScopeListener(true)->request($closed);
    }

    #[TestWith(['/api/v1/feeds'])]
    #[TestWith(['/api/%761/feeds'])]
    #[TestWith(['/api/%761/billing?organizationId=a'])]
    public function testOldFeaturesAreClosedHoweverTheyAreWritten(string $url): void
    {
        $event = new RequestEvent($this->createMock(HttpKernelInterface::class), Request::create($url), HttpKernelInterface::MAIN_REQUEST);
        $this->expectException(NotFoundHttpException::class);
        new MvpScopeListener(true)->request($event);
    }

    #[TestWith(['/api/v1/screen/trial'])]
    #[TestWith(['/api/v1/organizations/01a2aa69-1b59-7801-b8b2-9e9f504161c4/screen/trial'])]
    public function testScreensCanBeChangedInMvpMode(string $url): void
    {
        $event = new RequestEvent($this->createMock(HttpKernelInterface::class), Request::create($url), HttpKernelInterface::MAIN_REQUEST);
        new MvpScopeListener(true)->request($event);
        $this->assertFalse($event->hasResponse());
    }

    public function testAgentsCanConnectInMvpMode(): void
    {
        $event = new RequestEvent($this->createMock(HttpKernelInterface::class), Request::create('/mcp/'), HttpKernelInterface::MAIN_REQUEST);
        new MvpScopeListener(true)->request($event);
        $this->assertFalse($event->hasResponse());
    }
}
