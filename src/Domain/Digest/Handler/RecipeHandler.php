<?php

declare(strict_types=1);

namespace App\Domain\Digest\Handler;

use App\Domain\Digest\Message\PreviewRecipeMessage;
use App\Domain\Privacy\Exception\ConsentRequiredException;
use App\Domain\Privacy\Service\ConsentPolicy;
use App\Entity\Organization;
use App\Entity\RecipeDraft;
use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Messenger\MessageBusInterface;

/** Try a change, look at the result, keep it or not. One draft at a time for each person and digest. */
final readonly class RecipeHandler
{
    public function __construct(private EntityManagerInterface $em, private ConsentPolicy $consent, private MessageBusInterface $bus)
    {
    }

    /** @return array<string, mixed> */
    public function show(User $user, ?Organization $team = null): array
    {
        $draft = $this->draft($user, $team);

        return [
            'recipe' => ($team ?? $user)->getDigestRecipe(),
            'draft' => $draft instanceof RecipeDraft ? [
                'words' => $draft->getWords(),
                'status' => $draft->getStatus(),
                'recipe' => $draft->getRecipe(),
                'preview' => $draft->getPreview(),
            ] : null,
        ];
    }

    public function try(User $user, string $words, ?Organization $team = null): void
    {
        if (!$this->consent->allows($user, 'external_ai')) {
            throw new ConsentRequiredException('external_ai');
        }
        $draft = $this->em->wrapInTransaction(function () use ($user, $words, $team): RecipeDraft {
            // Two quick requests must not leave two drafts.
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $this->forget($user, $team);
            $draft = new RecipeDraft($user, trim($words), $team);
            $this->em->persist($draft);

            return $draft;
        });
        $this->bus->dispatch(new PreviewRecipeMessage($draft->getId()->toRfc4122()));
    }

    public function keep(User $user, ?Organization $team = null): void
    {
        $draft = $this->draft($user, $team);

        if (!$draft instanceof RecipeDraft || RecipeDraft::READY !== $draft->getStatus()) {
            throw new ConflictHttpException('There is no finished draft to keep.');
        }
        ($team ?? $user)->setDigestRecipe($draft->getRecipe());
        $this->em->remove($draft);
        $this->em->flush();
    }

    public function discard(User $user, ?Organization $team = null): void
    {
        $this->forget($user, $team);
    }

    /** Back to the digest everybody starts with. */
    public function reset(User|Organization $scope): void
    {
        $scope->setDigestRecipe(null);
        $this->em->flush();
    }

    private function draft(User $user, ?Organization $team): ?RecipeDraft
    {
        return $this->em->getRepository(RecipeDraft::class)->findOneBy(['owner' => $user, 'organization' => $team], ['id' => 'DESC']);
    }

    private function forget(User $user, ?Organization $team): void
    {
        foreach ($this->em->getRepository(RecipeDraft::class)->findBy(['owner' => $user, 'organization' => $team]) as $draft) {
            $this->em->remove($draft);
        }
        $this->em->flush();
    }
}
