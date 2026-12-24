<?php

declare(strict_types=1);

namespace App\Infrastructure\MCP;

use App\Domain\AI\Service\ArticleTextCleaner;
use App\Domain\Digest\Handler\DigestHandler;
use App\Domain\Digest\Handler\SourceHandler;
use App\Domain\Digest\Service\SourcePolicy;
use App\Domain\Organization\Handler\OrganizationHandler;
use App\Entity\Article;
use App\Entity\Organization;
use App\Entity\User;
use App\Entity\WeeklyDigest;

use function array_slice;

use const DATE_ATOM;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** What an agent can read: the digests, sources and articles of its user, and those of their teams. */
final readonly class DigestTools
{
    private const int MAX_DIGESTS = 10;

    private const int MAX_ARTICLES = 20;

    private const int EXCERPT_CHARACTERS = 1000;

    public function __construct(private Security $security, private DigestHandler $digests, private SourcePolicy $sources, private OrganizationHandler $teams, private EntityManagerInterface $em, private ArticleTextCleaner $cleaner)
    {
    }

    /** @return array{digests: list<array<string, mixed>>} */
    public function listDigests(): array
    {
        $readable = array_values(array_filter($this->digests->list($this->user()), static fn (WeeklyDigest $digest): bool => [] !== $digest->getItems()));

        return ['digests' => array_map(DigestHandler::output(...), array_slice($readable, 0, self::MAX_DIGESTS))];
    }

    /** @return array{personal: list<array<string, mixed>>, teams: list<array<string, mixed>>} */
    public function listSources(): array
    {
        $user = $this->user();

        return [
            'personal' => array_map(SourceHandler::output(...), $this->sources->all($user)),
            'teams' => array_map(fn (Organization $team): array => ['team' => $team->getName(), 'sources' => array_map(SourceHandler::output(...), $this->sources->all($team))], $this->teams->list($user)),
        ];
    }

    /** @return array{articles: list<array<string, mixed>>} */
    public function searchArticles(string $query): array
    {
        $user = $this->user();
        // The user typed words, not a pattern: % and _ mean themselves.
        $pattern = '%'.addcslashes(mb_strtolower(mb_substr(trim($query), 0, 200)), '%_\\').'%';
        $dql = $this->em->createQueryBuilder()->select('a, f, t', 'COALESCE(a.publishedAt, a.createdAt) AS HIDDEN newest')->from(Article::class, 'a')->join('a.feed', 'f')->leftJoin('f.organization', 't')
            ->where('((f.organization IS NULL AND f.owner = :user) OR f.organization IN (:teams))')
            ->andWhere('(LOWER(a.title) LIKE :query OR LOWER(a.summary) LIKE :query OR LOWER(a.content) LIKE :query)')
            ->setParameter('user', $user)->setParameter('teams', array_map(static fn (Organization $team): string => $team->getId()->toRfc4122(), $this->teams->list($user)))->setParameter('query', $pattern)
            ->orderBy('newest', 'DESC')->setMaxResults(self::MAX_ARTICLES);
        /** @var list<Article> $articles */
        $articles = $dql->getQuery()->getResult();

        return ['articles' => array_map($this->article(...), $articles)];
    }

    /** @return array<string, mixed> */
    private function article(Article $article): array
    {
        return [
            'title' => $this->cleaner->clean($article->getTitle()),
            'url' => $article->getUrl(),
            'source' => $this->cleaner->clean($article->getFeed()->getTitle()),
            'team' => $article->getFeed()->getOrganization()?->getName(),
            'publishedAt' => $article->getPublishedAt()?->format(DATE_ATOM),
            'excerpt' => mb_substr($this->cleaner->clean($article->getSummary() ?? $article->getContent() ?? ''), 0, self::EXCERPT_CHARACTERS),
        ];
    }

    private function user(): User
    {
        $user = $this->security->getUser();

        if (!$user instanceof User || $user->isDeleted() || $user->isProcessingRestricted()) {
            throw new AccessDeniedException();
        }

        return $user;
    }
}
