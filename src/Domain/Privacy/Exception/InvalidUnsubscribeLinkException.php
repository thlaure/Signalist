<?php

declare(strict_types=1);

namespace App\Domain\Privacy\Exception;

use App\Infrastructure\Exception\ProblemException;
use Symfony\Component\HttpFoundation\Response;

final class InvalidUnsubscribeLinkException extends ProblemException
{
    public function __construct()
    {
        parent::__construct(
            type: self::buildTypeUri('invalid-unsubscribe-link'),
            title: 'Invalid Unsubscribe Link',
            status: Response::HTTP_BAD_REQUEST,
            detail: 'The unsubscribe link is invalid.',
        );
    }
}
