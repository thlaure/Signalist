import type { TFunction } from 'i18next';
import { errorMessage, problemSlug } from './errors';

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
  /** Null when this person gave no usable name. */
  invitedBy: string | null;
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

/** Empty for someone who gave no name, seen by those who do not get the addresses. */
export function memberName({ name, email }: TeamMember): string {
  return name || email || '';
}

export function invitationTitle({ team, invitedBy }: OwnInvitation, t: TFunction): string {
  return invitedBy
    ? t('teams.invitationTitleBy', { name: invitedBy, team })
    : t('teams.invitationTitle', { team });
}

/** Keeps a valid invitation from looking dead when only the team is full or the network is down. */
export function invitationError(error: unknown, t: TFunction): string {
  return problemSlug(error) === 'plan-limit-reached'
    ? t('teams.invitationFull')
    : errorMessage(error, t, 'teams.invitationFailed');
}
