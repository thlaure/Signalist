<?php

declare(strict_types=1);

namespace App\Domain\Screen\Handler;

use App\Domain\Privacy\Exception\ConsentRequiredException;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Domain\Screen\Message\DrawScreenMessage;
use App\Domain\Screen\Port\ScreenWriterInterface;
use App\Entity\Organization;
use App\Entity\Screen;
use App\Entity\User;

use function array_slice;

use Closure;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

use function in_array;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Messenger\MessageBusInterface;

/** Ask for a change, look at it, keep it or not. The original screen is always one step away. */
final readonly class ScreenHandler
{
    public function __construct(private EntityManagerInterface $em, private ConsentPolicy $consent, private ScreenWriterInterface $writer, private MessageBusInterface $bus)
    {
    }

    /** @return array{available: bool, screen: ?array<string, mixed>, trial: ?array<string, mixed>} */
    public function show(User $user, ?Organization $team = null): array
    {
        return ['available' => $this->writer->configured(), 'screen' => self::output($this->kept($user, $team)), 'trial' => self::output($this->trial($user, $team))];
    }

    /**
     * The change applies to what the user sees: their trial, else the kept screen, else the original.
     * The trial it changes stays until the new one is kept, to come back to it when the AI fails.
     */
    public function ask(User $user, string $words, ?Organization $team = null): void
    {
        if (!$this->consent->allows($user, 'external_ai')) {
            throw new ConsentRequiredException('external_ai');
        }

        if (!$this->writer->configured()) {
            throw new ServiceUnavailableHttpException(message: 'Screens cannot be changed yet.');
        }
        $screen = $this->alone($user, function () use ($user, $words, $team): Screen {
            $trials = $this->trials($user, $team);
            $working = array_find($trials, static fn (Screen $trial): bool => Screen::TRIAL === $trial->getStatus());
            $this->remove(...array_filter($trials, static fn (Screen $trial): bool => $trial !== $working));
            $screen = new Screen($user, trim(preg_replace('/\s+/u', ' ', $words) ?? $words), $team, $working ?? $this->kept($user, $team));
            $this->em->persist($screen);

            return $screen;
        });
        $this->draw($screen);
    }

    /** The browser runs the code first, so it is the one that knows when it is broken. */
    public function reportFailure(User $user, string $id, string $error, ?Organization $team = null): void
    {
        $screen = $this->alone($user, function () use ($user, $id, $error, $team): ?Screen {
            $trial = $this->trial($user, $team);

            // Another tab may have asked for something else since.
            if (Screen::TRIAL !== $trial?->getStatus() || $trial->getId()->toRfc4122() !== $id) {
                return null;
            }

            return $trial->broken($error) ? $trial : null;
        });

        if ($screen instanceof Screen) {
            $this->draw($screen);
        }
    }

    public function keep(User $user, ?Organization $team = null): void
    {
        $this->alone($user, function () use ($user, $team): void {
            if ($team instanceof Organization) {
                $this->em->refresh($team, LockMode::PESSIMISTIC_WRITE);
            }
            $trials = $this->trials($user, $team);
            $trial = array_shift($trials);

            if (Screen::TRIAL !== $trial?->getStatus()) {
                throw new ConflictHttpException('There is no working trial to keep.');
            }
            $kept = $this->kept($user, $team);
            $this->remove(...$trials, ...$kept instanceof Screen ? [$kept] : []);
            $trial->keep();
        });
    }

    /** Dropping a request that gave nothing goes back to the trial before it. */
    public function discard(User $user, ?Organization $team = null): void
    {
        $this->alone($user, function () use ($user, $team): void {
            $trials = $this->trials($user, $team);
            $this->remove(...Screen::TRIAL === ($trials[0] ?? null)?->getStatus() ? $trials : array_slice($trials, 0, 1));
        });
    }

    public function restoreOriginal(User $user, ?Organization $team = null): void
    {
        $kept = $this->kept($user, $team);

        if ($kept instanceof Screen) {
            $this->remove($kept);
            $this->em->flush();
        }
    }

    /** @return array<string, mixed>|null */
    public static function output(?Screen $screen): ?array
    {
        if (!$screen instanceof Screen) {
            return null;
        }
        $isReady = in_array($screen->getStatus(), [Screen::TRIAL, Screen::KEPT], true);

        return [
            'id' => $screen->getId()->toRfc4122(),
            'requests' => $screen->getRequests(),
            'status' => $screen->isLost() ? Screen::FAILED : $screen->getStatus(),
            // Until the new screen is ready, the user keeps the one they are changing.
            'code' => $isReady ? $screen->getCode() : $screen->getBase(),
        ];
    }

    /**
     * Two requests of one user must not mix their trials.
     *
     * @template T
     *
     * @param Closure(): T $change
     *
     * @return T
     */
    private function alone(User $user, Closure $change): mixed
    {
        return $this->em->wrapInTransaction(function () use ($user, $change): mixed {
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE);

            return $change();
        });
    }

    private function draw(Screen $screen): void
    {
        $this->bus->dispatch(new DrawScreenMessage($screen->getId()->toRfc4122()));
    }

    private function remove(Screen ...$screens): void
    {
        foreach ($screens as $screen) {
            $this->em->remove($screen);
        }
    }

    private function kept(User $user, ?Organization $team): ?Screen
    {
        return $this->em->getRepository(Screen::class)->findOneBy([...$team instanceof Organization ? ['organization' => $team] : ['owner' => $user, 'organization' => null], 'status' => Screen::KEPT]);
    }

    private function trial(User $user, ?Organization $team): ?Screen
    {
        return $this->trials($user, $team)[0] ?? null;
    }

    /** @return list<Screen> the newest first, then the working one it changes */
    private function trials(User $user, ?Organization $team): array
    {
        return $this->em->getRepository(Screen::class)->findBy(['owner' => $user, 'organization' => $team, 'status' => [Screen::PENDING, Screen::TRIAL, Screen::FAILED]], ['id' => 'DESC']);
    }
}
