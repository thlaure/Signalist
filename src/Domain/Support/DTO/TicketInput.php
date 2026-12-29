<?php

declare(strict_types=1);

namespace App\Domain\Support\DTO;

use App\Entity\Ticket;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class TicketInput
{
    public function __construct(
        #[Assert\Choice(choices: [Ticket::BUG, Ticket::IDEA])] public string $kind,
        #[Assert\NotBlank(normalizer: 'trim')] #[Assert\Length(max: 100)] public string $title,
        #[Assert\NotBlank(normalizer: 'trim')] #[Assert\Length(max: 3000)] public string $body,
    ) {
    }
}
