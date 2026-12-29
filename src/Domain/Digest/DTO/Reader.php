<?php

declare(strict_types=1);

namespace App\Domain\Digest\DTO;

/** What the sorting knows about whoever gets the email. The texts are ready for the AI: no name, no address. */
final readonly class Reader
{
    /**
     * @param list<string> $sources titles of the followed sources, a hint about the reader's field
     * @param list<string> $liked titles of articles found useful, newest first
     * @param list<string> $disliked titles of articles of no interest, newest first
     * @param array<string, float> $sourceOpinions from -1 to 1, by title of the source as the reader sees it
     */
    public function __construct(
        public array $sources = [],
        public string $goal = '',
        public array $liked = [],
        public array $disliked = [],
        public array $sourceOpinions = [],
    ) {
    }
}
