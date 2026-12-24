<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistence;

use App\Entity\User;
use App\Infrastructure\Persistence\Auth\DoctrineUserRepository;
use App\Tests\Integration\DatabaseTestCase;
use DateTimeImmutable;

final class DoctrineUserRepositoryTest extends DatabaseTestCase
{
    private DoctrineUserRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new DoctrineUserRepository($this->entityManager);
    }

    public function testSaveAndFind(): void
    {
        $user = new User();
        $user->setEmail('test@example.com');
        $user->setPassword('hashed_password');

        $this->repository->save($user);

        $found = $this->repository->find($user->getId()->toRfc4122());

        $this->assertNotNull($found);
        $this->assertSame('test@example.com', $found->getEmail());
    }

    public function testFindReturnsNullForInvalidUuid(): void
    {
        $this->assertNull($this->repository->find('invalid'));
    }

    public function testFindByEmail(): void
    {
        $user = new User();
        $user->setEmail('find@example.com');
        $user->setPassword('hashed');
        $this->repository->save($user);

        $found = $this->repository->findByEmail('find@example.com');

        $this->assertNotNull($found);
        $this->assertSame($user->getId()->toRfc4122(), $found->getId()->toRfc4122());
    }

    public function testFindByEmailIgnoresCase(): void
    {
        $user = new User()->setEmail('Thomas@Example.com')->setPassword('hashed');
        $this->repository->save($user);

        $this->assertSame($user, $this->repository->findByEmail(' thomas@example.COM '));
    }

    public function testFindByEmailPrefersExactSpellingThenVerifiedThenOldest(): void
    {
        $oldest = new User()->setEmail('Bob@example.com')->setPassword('hashed');
        $verified = new User()->setEmail('bob@example.com')->setPassword('hashed')->setEmailVerifiedAt(new DateTimeImmutable());
        $newest = new User()->setEmail('boB@example.com')->setPassword('hashed');
        foreach ([$newest, $verified, $oldest] as $user) {
            $this->repository->save($user);
        }
        $this->entityManager->getConnection()->executeStatement('UPDATE "user" SET created_at = \'2020-01-01\' WHERE email = \'Bob@example.com\'');

        $this->assertSame($oldest, $this->repository->findByEmail('Bob@example.com'));
        $this->assertSame($newest, $this->repository->findByEmail('boB@example.com'));
        $this->assertSame($verified, $this->repository->findByEmail('bob@example.com'));
        $this->assertSame($verified, $this->repository->findByEmail('BOB@example.com'));

        $verified->setEmailVerifiedAt(null);
        $this->repository->save($verified);
        $this->assertSame($oldest, $this->repository->findByEmail('BOB@example.com'));
    }

    public function testFindByEmailReturnsNullForNonexistent(): void
    {
        $this->assertNull($this->repository->findByEmail('noone@example.com'));
    }
}
