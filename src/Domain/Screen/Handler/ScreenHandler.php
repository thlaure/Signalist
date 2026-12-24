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
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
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

    /** The change applies to what the user sees: their trial, else the kept screen, else the original. */
    public function ask(User $user, string $words, ?Organization $team = null): void
    {
        if (!$this->consent->allows($user, 'external_ai')) {
            throw new ConsentRequiredException('external_ai');
        }

        if (!$this->writer->configured()) {
            throw new ServiceUnavailableHttpException(message: 'Screens cannot be changed yet.');
        }
        $screen = $this->em->wrapInTransaction(function () use ($user, $words, $team): Screen {
            // Two quick requests must not leave two trials.
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $trial = $this->trial($user, $team);
            $screen = new Screen($user, trim(preg_replace('/\s+/u', ' ', $words) ?? $words), $team, Screen::TRIAL === $trial?->getStatus() ? $trial : $this->kept($user, $team));

            if ($trial instanceof Screen) {
                $this->em->remove($trial);
            }
            $this->em->persist($screen);

            return $screen;
        });
        $this->draw($screen);
    }

    /** The browser runs the code first, so it is the one that knows when it is broken. */
    public function reportFailure(User $user, string $id, string $error, ?Organization $team = null): void
    {
        $trial = $this->trial($user, $team);

        // Another tab may have asked for something else since.
        if (Screen::TRIAL !== $trial?->getStatus() || $trial->getId()->toRfc4122() !== $id) {
            return;
        }
        $canRetry = $trial->broken($error);
        $this->em->flush();

        if ($canRetry) {
            $this->draw($trial);
        }
    }

    public function keep(User $user, ?Organization $team = null): void
    {
        $trial = $this->trial($user, $team);

        if (Screen::TRIAL !== $trial?->getStatus()) {
            throw new ConflictHttpException('There is no working trial to keep.');
        }
        $this->em->wrapInTransaction(function () use ($user, $team, $trial): void {
            $this->em->refresh($team ?? $user, LockMode::PESSIMISTIC_WRITE);
            $this->remove($this->kept($user, $team));
            $trial->keep();
        });
    }

    public function discard(User $user, ?Organization $team = null): void
    {
        $this->remove($this->trial($user, $team));
        $this->em->flush();
    }

    public function restoreOriginal(User $user, ?Organization $team = null): void
    {
        $this->remove($this->kept($user, $team));
        $this->em->flush();
    }

    /** @return array<string, mixed>|null */
    public static function output(?Screen $screen): ?array
    {
        return $screen instanceof Screen ? ['id' => $screen->getId()->toRfc4122(), 'requests' => $screen->getRequests(), 'status' => $screen->getStatus(), 'code' => $screen->getCode()] : null;
    }

    private function draw(Screen $screen): void
    {
        $this->bus->dispatch(new DrawScreenMessage($screen->getId()->toRfc4122()));
    }

    private function remove(?Screen $screen): void
    {
        if ($screen instanceof Screen) {
            $this->em->remove($screen);
        }
    }

    private function kept(User $user, ?Organization $team): ?Screen
    {
        return $this->em->getRepository(Screen::class)->findOneBy([...$team instanceof Organization ? ['organization' => $team] : ['owner' => $user, 'organization' => null], 'status' => Screen::KEPT]);
    }

    private function trial(User $user, ?Organization $team): ?Screen
    {
        return $this->em->getRepository(Screen::class)->findOneBy(['owner' => $user, 'organization' => $team, 'status' => [Screen::PENDING, Screen::TRIAL, Screen::FAILED]]);
    }
}
