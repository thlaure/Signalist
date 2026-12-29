<?php

declare(strict_types=1);

namespace App\Domain\Digest\Exception;

use App\Infrastructure\Exception\ProblemException;
use Symfony\Component\HttpFoundation\Response;

final class InvalidRatingLinkException extends ProblemException
{
    public function __construct()
    {
        parent::__construct(
            type: self::buildTypeUri('invalid-rating-link'),
            title: 'Invalid Rating Link',
            status: Response::HTTP_BAD_REQUEST,
            detail: 'The link is invalid, or its email no longer exists.',
        );
    }
}
