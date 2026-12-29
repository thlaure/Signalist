<?php

declare(strict_types=1);

namespace App\Domain\Feed\Exception;

use RuntimeException;

/** The site says that robots, or AI tools, may not read it. */
final class WebsiteRefusesException extends RuntimeException
{
}
