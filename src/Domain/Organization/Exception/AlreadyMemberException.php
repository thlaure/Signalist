<?php

declare(strict_types=1);

namespace App\Domain\Organization\Exception;

use App\Infrastructure\Exception\ProblemException;
use Symfony\Component\HttpFoundation\Response;

final class AlreadyMemberException extends ProblemException
{
    public function __construct()
    {
        parent::__construct(self::buildTypeUri('already-member'), 'Already a member', Response::HTTP_CONFLICT, 'This person is already in the team.');
    }
}
