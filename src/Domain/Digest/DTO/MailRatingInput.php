<?php

declare(strict_types=1);

namespace App\Domain\Digest\DTO;

/** An opinion given from an email, without signing in. */
final readonly class MailRatingInput
{
    /** @param int $article position in the email, from 0 */
    public function __construct(public string $digest, public int $article, public bool $isUseful, public string $signature)
    {
    }
}
