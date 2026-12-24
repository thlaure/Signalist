<?php

declare(strict_types=1);

// Run in parallel by AuthRateLimiterTest: disk counters and a file lock, as in production.

use App\Infrastructure\Auth\AuthRateLimiter;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

require dirname(__DIR__, 4).'/vendor/autoload.php';

$directory = getenv('RATE_LIMIT_DIRECTORY') ?: throw new RuntimeException('Missing directory.');
$locks = new LockFactory(new FlockStore($directory));
$factory = static fn (string $id, int $limit): RateLimiterFactory => new RateLimiterFactory(
    ['id' => $id, 'policy' => 'sliding_window', 'limit' => $limit, 'interval' => '1 hour'],
    new CacheStorage(new FilesystemAdapter('', 0, $directory)),
    $locks,
);
$unused = $factory('unused', 1);
$limiter = new AuthRateLimiter($factory('login_account', 5), $factory('login_ip', 100), $unused, $unused, $unused, $unused);
$request = Request::create('/', server: ['REMOTE_ADDR' => '192.0.2.1']);

echo "ready\n";

while (!file_exists($directory.'/go')) {
    usleep(500);
    clearstatcache();
}

for ($i = 0; $i < 5; ++$i) {
    try {
        $limiter->consumeLogin($request, 'owner@example.com');
        echo "accepted\n";
    } catch (TooManyRequestsHttpException) {
    }
}
