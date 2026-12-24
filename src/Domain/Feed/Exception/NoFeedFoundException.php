<?php

declare(strict_types=1);

namespace App\Domain\Feed\Exception;

use RuntimeException;

/** The address answers, but it is neither a feed nor a page that announces one. */
final class NoFeedFoundException extends RuntimeException
{
}
