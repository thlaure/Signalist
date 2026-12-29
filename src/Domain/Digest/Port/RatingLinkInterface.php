<?php

declare(strict_types=1);

namespace App\Domain\Digest\Port;

use App\Entity\WeeklyDigest;

interface RatingLinkInterface
{
    /** @param int $article position in the email, from 0 */
    public function url(WeeklyDigest $digest, int $article, bool $isUseful): string;

    public function isValid(string $digestId, int $article, string $signature): bool;
}
