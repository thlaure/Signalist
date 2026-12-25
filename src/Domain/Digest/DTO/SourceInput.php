<?php

declare(strict_types=1);

namespace App\Domain\Digest\DTO;

use App\Infrastructure\Validator\SsrfSafeUrl;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SourceInput
{
    /** "example.com", "www.example.com/blog" or "example.com:8080", but no other scheme and no "user@host". */
    private const string ADDRESS_WITHOUT_SCHEME = '~^[\p{L}\p{N}-]+(?:\.[\p{L}\p{N}-]+)+(?::\d+)?(?:[/?#]\S*)?$~u';

    #[Assert\NotBlank]
    #[Assert\Url(protocols: ['https', 'http'])]
    #[Assert\Length(max: 2048)]
    #[SsrfSafeUrl]
    public string $url;

    public function __construct(string $url)
    {
        $url = trim($url);
        $this->url = 1 === preg_match(self::ADDRESS_WITHOUT_SCHEME, $url) ? 'https://'.$url : $url;
    }
}
