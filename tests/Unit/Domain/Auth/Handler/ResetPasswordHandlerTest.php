<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Auth\Handler;

use App\Domain\Auth\Command\ResetPasswordCommand;
use App\Domain\Auth\Exception\InvalidResetLinkException;
use App\Domain\Auth\Handler\ResetPasswordHandler;
use App\Domain\Auth\Port\AgentKeyRevokerInterface;
use App\Domain\Auth\Port\PasswordResetLinkInterface;
use App\Domain\Auth\Port\UserRepositoryInterface;
use App\Entity\User;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class ResetPasswordHandlerTest extends TestCase
{
    public function testValidLinkChangesThePasswordAndVerifiesTheEmail(): void
    {
        $user = $this->user();
        $this->reset($user, true, 1);

        $this->assertSame('new-hash', $user->getPassword());
        $this->assertTrue($user->isEmailVerified());
    }

    public function testExistingVerificationDateIsKept(): void
    {
        $verifiedAt = new DateTimeImmutable('-1 month');
        $user = $this->user()->setEmailVerifiedAt($verifiedAt);
        $this->reset($user, true, 1);

        $this->assertSame($verifiedAt, $user->getEmailVerifiedAt());
    }

    #[DataProvider('refusedAccounts')]
    public function testRefusedLinkChangesNothing(?User $user, bool $validLink): void
    {
        $this->expectException(InvalidResetLinkException::class);
        $this->reset($user, $validLink, 0);
    }

    /** @return iterable<string, array{?User, bool}> */
    public static function refusedAccounts(): iterable
    {
        yield 'unknown account' => [null, true];
        yield 'invalid signature' => [new User()->setPassword('old-hash'), false];
        yield 'deleted account' => [new User()->setPassword('old-hash')->setDeletedAt(new DateTimeImmutable()), true];
    }

    private function user(): User
    {
        return new User()->setEmail('owner@example.com')->setPassword('old-hash');
    }

    private function reset(?User $user, bool $validLink, int $saves): void
    {
        $link = $this->createMock(PasswordResetLinkInterface::class);
        $link->method('isValid')->willReturn($validLink);
        $users = $this->createMock(UserRepositoryInterface::class);
        $users->method('find')->willReturn($user);
        $users->expects($this->exactly($saves))->method('save');
        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->expects($this->exactly($saves))->method('hashPassword')->willReturn('new-hash');

        $agentKeys = $this->createMock(AgentKeyRevokerInterface::class);
        $agentKeys->expects($this->exactly($saves))->method('revokeAll');

        new ResetPasswordHandler($link, $users, $hasher, $agentKeys)(new ResetPasswordCommand('id', 1, 'signature', 'new password'));
    }
}
