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

const MAX_SIMILAR = 3;
/** Shorter words (the, les, une) are in every title. */
const MIN_WORD = 4;

function words(text: string): string[] {
  return text
    .toLowerCase()
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .split(/[^\p{L}\p{N}]+/u)
    .filter((word) => word.length >= MIN_WORD);
}

/** The tickets that share the most words with a title, plurals included. */
export function similarTickets(title: string, tickets: Ticket[]): Ticket[] {
  const wanted = words(title);
  const isSame = (one: string, other: string) =>
    one.startsWith(other) || other.startsWith(one);

  return tickets
    .map((ticket) => {
      const own = words(ticket.title);

      return { ticket, score: wanted.filter((word) => own.some((other) => isSame(word, other))).length };
    })
    .filter(({ score }) => score > 0)
    .sort((one, other) => other.score - one.score)
    .slice(0, MAX_SIMILAR)
    .map(({ ticket }) => ticket);
}
