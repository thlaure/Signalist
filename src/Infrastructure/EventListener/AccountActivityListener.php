<?php

declare(strict_types=1);

namespace App\Infrastructure\EventListener;

use App\Domain\Privacy\Service\AccountActivity;
use App\Entity\User;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/** Without sessions, each request of the app and of an agent is a login. */
final readonly class AccountActivityListener
{
    public function __construct(private AccountActivity $activity)
    {
    }

    #[AsEventListener]
    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();

        if ($user instanceof User) {
            $this->activity->record($user);
        }
    }
}
