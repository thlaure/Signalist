<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Auth;

use App\Infrastructure\Auth\AuthRateLimiter;

use const PHP_BINARY;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Process\Process;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class AuthRateLimiterTest extends TestCase
{
    private AuthRateLimiter $limiter;

    protected function setUp(): void
    {
        $this->limiter = new AuthRateLimiter(
            $this->factory('login_account', 2),
            $this->factory('login_ip', 4),
            $this->factory('register', 1),
            $this->factory('reset_password', 1),
            $this->factory('account_mail_ip', 3),
            $this->factory('account_mail_recipient', 1),
        );
    }

    public function testLoginFailuresAreCountedPerNormalizedEmailAndIp(): void
    {
        $this->limiter->consumeLogin($this->from('192.0.2.1'), 'Owner@example.com');
        $this->limiter->consumeLogin($this->from('192.0.2.1'), 'owner@EXAMPLE.com');

        $this->assertFalse($this->isLoginBlocked('192.0.2.2', 'owner@example.com'));
        $this->assertFalse($this->isLoginBlocked('192.0.2.1', 'other@example.com'));
        $this->assertTrue($this->isLoginBlocked('192.0.2.1', 'owner@example.com'));
    }

    public function testSuccessClearsTheAccountButNotTheIp(): void
    {
        $request = $this->from('192.0.2.1');
        foreach (['b@example.com', 'c@example.com', 'a@example.com'] as $email) {
            $this->limiter->consumeLogin($request, $email);
        }
        // Three failures on the IP. Successful logins neither add to them nor clear them.
        for ($i = 0; $i < 5; ++$i) {
            $this->limiter->consumeLogin($request, 'a@example.com');
            $this->limiter->releaseLogin($request, 'a@example.com');
        }
        $this->limiter->consumeLogin($request, 'd@example.com');
        $this->assertTrue($this->isLoginBlocked('192.0.2.1', 'a@example.com'));
    }

    public function testABlockedAccountDoesNotBlockItsNetwork(): void
    {
        for ($i = 0; $i < 10; ++$i) {
            $this->isLoginBlocked('192.0.2.1', 'owner@example.com');
        }
        $this->assertFalse($this->isLoginBlocked('192.0.2.1', 'colleague@example.com'));
    }

    public function testParallelProcessesCannotExceedTheLimit(): void
    {
        $directory = sys_get_temp_dir().'/rate-limit-'.bin2hex(random_bytes(8));
        mkdir($directory);

        try {
            $processes = [];
            for ($i = 0; $i < 20; ++$i) {
                $process = new Process([PHP_BINARY, __DIR__.'/consume_login.php'], env: ['RATE_LIMIT_DIRECTORY' => $directory]);
                $process->start();
                $processes[] = $process;
            }
            // The processes wait for this file, so that they all try at the same moment.
            foreach ($processes as $process) {
                $process->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'ready'));
            }
            touch($directory.'/go');
            $accepted = 0;
            foreach ($processes as $process) {
                $process->wait();
                $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
                $accepted += substr_count($process->getOutput(), 'accepted');
            }
            $this->assertSame(5, $accepted);
        } finally {
            new Filesystem()->remove($directory);
        }
    }

    public function testIpv6AddressesOfOneCustomerShareALimit(): void
    {
        $this->limiter->consumeRegister($this->from('2001:db8:1:1::1'));
        $this->limiter->consumeRegister($this->from('2001:db8:1:2::1'));

        $this->expectException(TooManyRequestsHttpException::class);
        $this->limiter->consumeRegister($this->from('2001:db8:1:1:ffff::9'));
    }

    public function testMailToOneRecipientIsLimitedAcrossIps(): void
    {
        $this->limiter->consumeForgotPassword($this->from('192.0.2.1'), 'owner@example.com');
        $this->limiter->consumeResendVerification($this->from('192.0.2.1'), 'owner@example.com');

        $this->expectException(TooManyRequestsHttpException::class);
        $this->limiter->consumeForgotPassword($this->from('192.0.2.2'), 'OWNER@example.com');
    }

    private function isLoginBlocked(string $ip, string $email): bool
    {
        try {
            $this->limiter->consumeLogin($this->from($ip), $email);
        } catch (TooManyRequestsHttpException $exception) {
            $this->assertGreaterThanOrEqual(1, $exception->getHeaders()['Retry-After']);

            return true;
        }

        return false;
    }

    private function from(string $ip): Request
    {
        return Request::create('/', server: ['REMOTE_ADDR' => $ip]);
    }

    private function factory(string $id, int $limit): RateLimiterFactory
    {
        return new RateLimiterFactory(
            ['id' => $id, 'policy' => 'sliding_window', 'limit' => $limit, 'interval' => '1 hour'],
            new InMemoryStorage(),
        );
    }
}
