<?php

declare(strict_types=1);

namespace App\Domain\Privacy\Port;

use App\Entity\User;

interface UnsubscribeLinkInterface
{
    /** Frontend page that asks for confirmation before unsubscribing. */
    public function pageUrl(User $user): string;

    /** Public API URL for the List-Unsubscribe header (RFC 8058, POST only). */
    public function oneClickUrl(User $user): string;
}
