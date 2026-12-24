<?php

declare(strict_types=1);

namespace App\Domain\Auth\Exception;

use App\Infrastructure\Exception\ProblemException;
use Symfony\Component\HttpFoundation\Response;

final class InvalidResetLinkException extends ProblemException
{
    public function __construct()
    {
        parent::__construct(
            type: self::buildTypeUri('invalid-reset-link'),
            title: 'Invalid Reset Link',
            status: Response::HTTP_BAD_REQUEST,
            detail: 'The password reset link is invalid, expired or already used.',
        );
    }
}
