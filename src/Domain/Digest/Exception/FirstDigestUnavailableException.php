<?php

declare(strict_types=1);

namespace App\Domain\Digest\Exception;

use App\Infrastructure\Exception\ProblemException;
use Symfony\Component\HttpFoundation\Response;

final class FirstDigestUnavailableException extends ProblemException
{
    public static function alreadyServed(): self
    {
        return new self('first-digest-already-exists', 'You already have a digest.');
    }

    public static function selectionRequired(): self
    {
        return new self('source-selection-required', 'Select your active sources first.');
    }

    public static function noSource(): self
    {
        return new self('no-active-source', 'Add a source first.');
    }

    public static function sourceNotRead(): self
    {
        return new self('source-not-read-yet', 'Some sources have not been read yet. Try again in a minute.');
    }

    private function __construct(string $type, string $detail)
    {
        parent::__construct(self::buildTypeUri($type), 'First digest unavailable', Response::HTTP_CONFLICT, $detail);
    }
}
