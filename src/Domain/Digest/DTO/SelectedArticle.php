<?php

declare(strict_types=1);

namespace App\Domain\Digest\DTO;

use Symfony\Component\Uid\Uuid;

/** One article picked for an edition. The reader sees its real title; only the prompt fields go to the AI. */
final readonly class SelectedArticle
{
    public function __construct(
        public string $title,
        public string $url,
        public string $source,
        public string $promptTitle,
        public string $promptText,
        public string $promptSource,
        public Uuid $feedId,
    ) {
    }
}
