<?php

declare(strict_types=1);

namespace App\UI\Controller;

use App\Domain\Digest\DTO\MailRatingInput;
use App\Domain\Digest\Handler\DigestHandler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** From the links of an email. POST only: mail scanners follow links with GET. */
final readonly class ArticleRatingController
{
    public function __construct(private DigestHandler $handler)
    {
    }

    #[Route('/api/v1/article-rating', methods: ['POST'])]
    public function __invoke(#[MapRequestPayload] MailRatingInput $input): Response
    {
        $this->handler->rateFromMail($input);

        return new Response(status: 204);
    }
}
