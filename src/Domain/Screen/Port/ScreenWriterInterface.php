<?php

declare(strict_types=1);

namespace App\Domain\Screen\Port;

use RuntimeException;

interface ScreenWriterInterface
{
    public function configured(): bool;

    /**
     * Write the code of a screen from what someone asks. No article ever reaches the model, only its field names.
     *
     * @param ?string $base the code to change, null for the original screen
     * @param array{code: string, error: string}|null $broken the previous answer, when it did not run
     *
     * @throws RuntimeException when the provider gives no usable code
     */
    public function write(string $request, ?string $base, string $locale, ?array $broken = null): string;
}
