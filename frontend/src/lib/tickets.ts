export type TicketKind = 'bug' | 'idea';

export interface Ticket {
  id: string;
  kind: TicketKind;
  title: string;
  /** Null until GitHub has it. */
  url: string | null;
  votes: number;
  hasVoted: boolean;
}

export interface Tickets {
  canOpen: boolean;
  canWrite: boolean;
  /** Most wanted first. */
  items: Ticket[];
}
