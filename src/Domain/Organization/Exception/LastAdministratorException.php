<?php

declare(strict_types=1);

namespace App\Domain\Organization\Exception;

use App\Infrastructure\Exception\ProblemException;
use Symfony\Component\HttpFoundation\Response;

final class LastAdministratorException extends ProblemException
{
    public function __construct()
    {
        parent::__construct(self::buildTypeUri('last-administrator'), 'Last administrator', Response::HTTP_CONFLICT, 'A team must retain an administrator.');
    }
}
