<?php

declare(strict_types=1);

namespace App\Domain\Auth\Handler;

use App\Domain\Auth\Command\RequestPasswordResetCommand;
use App\Domain\Auth\Message\SendPasswordResetEmailMessage;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Queues every request without looking the account up, so that neither the
 * response nor its timing reveals whether the email is registered.
 */
final readonly class RequestPasswordResetHandler
{
    public function __construct(
        private MessageBusInterface $messageBus,
    ) {
    }

    public function __invoke(RequestPasswordResetCommand $command): void
    {
        $this->messageBus->dispatch(new SendPasswordResetEmailMessage($command->email));
    }
}
