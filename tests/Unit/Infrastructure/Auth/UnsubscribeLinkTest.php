<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Auth;

use App\Entity\User;
use App\Infrastructure\Auth\UnsubscribeLink;

use const PHP_URL_QUERY;

use PHPUnit\Framework\TestCase;

final class UnsubscribeLinkTest extends TestCase
{
    public function testPageAndOneClickUrlsShareASignatureThatSurvivesAPasswordChange(): void
    {
        $link = new UnsubscribeLink('test-secret', 'https://app.example.com/', 'https://api.example.com/');
        $user = new User()->setEmail('owner@example.com')->setPassword('hash');
        $pageUrl = $link->pageUrl($user);
        $oneClickUrl = $link->oneClickUrl($user);
        $userId = $user->getId()->toRfc4122();

        $this->assertStringStartsWith('https://app.example.com/unsubscribe?userId='.$userId.'&signature=', $pageUrl);
        $this->assertStringStartsWith('https://api.example.com/api/v1/unsubscribe?userId='.$userId.'&signature=', $oneClickUrl);

        parse_str((string) parse_url($oneClickUrl, PHP_URL_QUERY), $query);
        $signature = $query['signature'] ?? null;
        $this->assertIsString($signature);
        $this->assertStringContainsString('&signature='.$signature, $pageUrl);
        $user->setPassword('another-hash');
        $this->assertTrue($link->isValid($user, $signature));
        $this->assertFalse($link->isValid($user, $signature.'0'));
        $this->assertFalse($link->isValid(new User()->setEmail('other@example.com'), $signature));
    }
}
