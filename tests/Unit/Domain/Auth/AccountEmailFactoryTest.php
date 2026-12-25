<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Auth;

use App\Domain\Auth\Service\AccountEmailFactory;
use App\Entity\User;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class AccountEmailFactoryTest extends TestCase
{
    #[TestWith(['Signalist <hello@example.com>', 'Signalist'])]
    #[TestWith(['"Équipe, Signalist" <hello@example.com>', 'Équipe, Signalist'])]
    #[TestWith(['hello@example.com', ''])]
    public function testSenderMayHaveAName(string $sender, string $name): void
    {
        $texts = ['subject' => 's', 'title' => 't', 'intro' => 'i', 'button' => 'b', 'expiry' => 'e', 'ignore' => 'g'];
        $user = new User()->setEmail('owner@example.com');
        $email = new AccountEmailFactory($sender)->create($user, ['en' => $texts, 'fr' => $texts], 'https://example.com');

        $from = $email->getFrom();
        $this->assertCount(1, $from);
        $this->assertSame('hello@example.com', $from[0]->getAddress());
        $this->assertSame($name, trim($from[0]->getName(), '"'));
        $email->ensureValidity();
    }
}
