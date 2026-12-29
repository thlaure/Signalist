<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

use App\Domain\Digest\Port\RatingLinkInterface;
use App\Entity\WeeklyDigest;

/** The signature covers one article of one email, and only lets its holder rate it. */
final readonly class RatingLink implements RatingLinkInterface
{
    private const string CONTEXT = 'rate-article';

    public function __construct(private string $appSecret, private string $frontendUrl)
    {
    }

    public function url(WeeklyDigest $digest, int $article, bool $isUseful): string
    {
        $id = $digest->getId()->toRfc4122();

        return rtrim($this->frontendUrl, '/').'/rate?'.http_build_query(['digest' => $id, 'article' => $article, 'useful' => $isUseful ? 1 : 0, 'signature' => $this->sign($id, $article)]);
    }

    public function isValid(string $digestId, int $article, string $signature): bool
    {
        return hash_equals($this->sign($digestId, $article), $signature);
    }

    private function sign(string $digestId, int $article): string
    {
        return hash_hmac('sha256', self::CONTEXT.'|'.$digestId.'|'.$article, $this->appSecret);
    }
}
