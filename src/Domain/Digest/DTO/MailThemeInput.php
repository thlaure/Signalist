<?php

declare(strict_types=1);

namespace App\Domain\Digest\DTO;

use App\Entity\MailTheme;
use App\Entity\Organization;

use const IMAGETYPE_JPEG;
use const IMAGETYPE_PNG;

use function in_array;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final readonly class MailThemeInput
{
    /** 100 KB once encoded: mail clients cut or delay heavier emails. */
    private const int MAX_LOGO = 140000;

    private const int MAX_LOGO_SIDE = 1000;

    public function __construct(
        #[Assert\Regex('/^#[0-9a-f]{6}$/iD')] public string $color,
        #[Assert\Choice(choices: MailTheme::STYLES)] public string $style,
        #[Assert\Length(max: 60)] #[Assert\Regex(Organization::PLAIN_NAME, message: 'Use a plain name, without a link.')] public string $name = '',
        #[Assert\Length(max: self::MAX_LOGO)] public ?string $logo = null,
        /** Only for a team: the other teams this person manages get the same look. */
        public bool $everyTeam = false,
    ) {
    }

    #[Assert\Callback]
    public function validateLogo(ExecutionContextInterface $context): void
    {
        if (null !== $this->logo && !$this->isImage($this->logo)) {
            $context->buildViolation('Use a PNG or JPEG image.')->atPath('logo')->addViolation();
        }
    }

    private function isImage(string $logo): bool
    {
        if (1 !== preg_match('#^data:image/(png|jpeg);base64,([A-Za-z0-9+/]+={0,2})$#D', $logo, $parts)) {
            return false;
        }
        $size = @getimagesizefromstring((string) base64_decode($parts[2], true));

        return false !== $size && ('png' === $parts[1] ? IMAGETYPE_PNG : IMAGETYPE_JPEG) === $size[2]
            && !in_array(0, [$size[0], $size[1]], true) && max($size[0], $size[1]) <= self::MAX_LOGO_SIDE;
    }
}
