export type TeamRole = 'admin' | 'curator' | 'reader';

export interface TeamSummary {
  id: string;
  name: string;
  role: TeamRole;
}

export interface TeamMember {
  id: string;
  name: string;
  /** Only administrators receive the addresses. */
  email: string | null;
  role: TeamRole;
  isYou: boolean;
}

export interface Team extends TeamSummary {
  memberLimit: number;
  members: TeamMember[];
  invitations: { id: string; email: string; role: TeamRole }[];
}

export interface OwnInvitation {
  id: string;
  team: string;
}

export interface TeamFirstDigest {
  canRequest: boolean;
  /** The slug of the problem that prevents the request. */
  reason: string | null;
  recipients: number;
}

export function canEditSources({ role }: TeamSummary): boolean {
  return role !== 'reader';
}

/** Pending invitations hold a place. A negative limit means no limit. */
export function isFull({ memberLimit, members, invitations }: Team): boolean {
  return memberLimit >= 0 && members.length + invitations.length >= memberLimit;
}

export function memberName({ name, email }: TeamMember): string {
  return name || email || '—';
}
