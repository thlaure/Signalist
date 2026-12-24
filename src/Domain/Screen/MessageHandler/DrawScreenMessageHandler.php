<?php

declare(strict_types=1);

namespace App\Domain\Screen\MessageHandler;

use App\Domain\Privacy\Service\ConsentPolicy;
use App\Domain\Screen\Message\DrawScreenMessage;
use App\Domain\Screen\Port\ScreenWriterInterface;
use App\Entity\Screen;
use App\Entity\User;
use App\Infrastructure\Async\JobLock;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;
use Throwable;

#[AsMessageHandler]
final readonly class DrawScreenMessageHandler
{
    public function __construct(private EntityManagerInterface $em, private JobLock $lock, private ConsentPolicy $consent, private ScreenWriterInterface $writer, private ?LoggerInterface $logger = null)
    {
    }

    public function __invoke(DrawScreenMessage $message): void
    {
        $this->lock->run('screen-'.$message->screenId, function () use ($message): void {
            $screen = $this->em->find(Screen::class, Uuid::fromString($message->screenId));

            if (!$screen instanceof Screen || Screen::PENDING !== $screen->getStatus()) {
                return;
            }
            $this->draw($screen);
            $this->em->flush();
        });
    }

    private function draw(Screen $screen): void
    {
        $owner = $screen->getOwner();

        if (!$owner instanceof User || !$this->consent->allows($owner, 'external_ai')) {
            $screen->failed();

            return;
        }
        $broken = null !== $screen->getCode() && null !== $screen->getError() ? ['code' => $screen->getCode(), 'error' => $screen->getError()] : null;

        try {
            $screen->drawn($this->writer->write($screen->getRequest(), $screen->getBase(), $owner->getLocale(), $broken));
        } catch (Throwable $exception) {
            $this->logger?->warning('Screen could not be written', ['screenId' => $screen->getId()->toRfc4122(), 'error' => $exception::class]);
            $screen->failed();
        }
    }
}
