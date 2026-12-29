<?php

declare(strict_types=1);

namespace App\Tests\Integration\Digest;

use App\Domain\Digest\Service\DigestStats;
use App\Entity\User;
use App\Entity\WeeklyDigest;
use App\Tests\Integration\DatabaseTestCase;

final class DigestStatsTest extends DatabaseTestCase
{
    public function testItCountsWhatPeopleReadAndFoundUseful(): void
    {
        $user = new User()->setEmail('reader@example.test')->setPassword('hash');
        $sent = new WeeklyDigest($user, '2026-12-21');
        $sent->complete(array_map(static fn (string $name): array => ['title' => $name, 'url' => 'https://example.com/'.$name, 'source' => 's', 'summary' => 'x'], ['a', 'b', 'c', 'd']));
        $sent->sent();
        $sent->rate('https://example.com/a', true);
        $sent->rate('https://example.com/b', true);
        $sent->rate('https://example.com/b', false);
        $sent->rate('https://example.com/unknown', true);
        $sent->markRead('https://example.com/c', true);
        $unsent = new WeeklyDigest($user, '2026-12-28');
        foreach ([$user, $sent, $unsent] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        $rows = new DigestStats($this->entityManager->getConnection())->weekly(8);
        $this->assertCount(1, $rows);
        unset($rows[0]['week']);
        $this->assertSame(['emails' => 1, 'articles' => 4, 'read' => 3, 'useful' => 1, 'useless' => 1], $rows[0]);
    }
}
