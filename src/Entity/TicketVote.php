<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** One person, one vote per ticket: the primary key says so. */
#[ORM\Entity]
#[ORM\Index(name: 'idx_ticket_vote_voter', columns: ['voter_id'])]
final readonly class TicketVote
{
    public function __construct(
        #[ORM\Id] #[ORM\ManyToOne(targetEntity: Ticket::class)] #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')] private Ticket $ticket,
        #[ORM\Id] #[ORM\ManyToOne(targetEntity: User::class)] #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')] private User $voter,
    ) {
    }

    public function getTicket(): Ticket
    {
        return $this->ticket;
    }

    public function getVoter(): User
    {
        return $this->voter;
    }
}
