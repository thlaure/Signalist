<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exception;

use App\Infrastructure\Exception\ProblemException;
use Symfony\Component\HttpFoundation\Response;

final class ActiveSubscriptionException extends ProblemException
{
    public function __construct()
    {
        parent::__construct(self::buildTypeUri('active-subscription'), 'Active subscription', Response::HTTP_CONFLICT, 'Cancel the subscription first.');
    }
}
