import type { PrivacyProfile } from '../api/privacy';

export type SourceErrorCode = 'no_feed' | 'unreachable' | 'duplicate';

export interface Source {
  id: string;
  title: string;
  url: string;
  status: string;
  lastError: string | null;
  errorCode: SourceErrorCode | null;
  lastFetchedAt: string | null;
}

export interface Sources {
  items: Source[];
  limit: number;
  selectionRequired: boolean;
}

export interface DigestItem {
  title: string;
  url: string;
  source: string;
  summary: string;
}

export interface Digest {
  id: string;
  /** Null for the user's own digest. */
  team: { id: string; name: string } | null;
  kind: 'weekly' | 'first';
  period: string;
  status: string;
  sentAt: string | null;
  items: DigestItem[];
}

export interface Digests {
  items: Digest[];
  configured: boolean;
  nextRunAt: string;
  canRequestFirst: boolean;
}

export type SourceState = 'searching' | 'read' | 'error' | 'paused' | 'duplicate';

const IN_PROGRESS_STATUSES = ['queued', 'generating', 'ready', 'sending'];

export function sourceState(source: Source): SourceState {
  // The server also pauses a source whose feed is already followed.
  if (source.errorCode === 'duplicate') return 'duplicate';
  if (source.status === 'paused') return 'paused';
  if (source.lastError || source.status === 'error') return 'error';

  return source.lastFetchedAt ? 'read' : 'searching';
}

export function activeSources(sources: Source[]): Source[] {
  return sources.filter((source) => source.status !== 'paused');
}

export function isInProgress(digest: Digest): boolean {
  return IN_PROGRESS_STATUSES.includes(digest.status);
}

/** False until one finished digest has something to read. */
export function hasReadableDigest(digests: Digest[]): boolean {
  return digests.some(
    (digest) => digest.items.length > 0 && !isInProgress(digest)
  );
}

export function personalDigests(digests: Digest[]): Digest[] {
  return digests.filter((digest) => digest.team === null);
}

/** The first digest, as long as no weekly one has replaced it in the user's mind. */
export function onlyFirstDigest(digests: Digest[]): Digest | null {
  const [digest] = digests;

  return digests.length === 1 && digest.kind === 'first' ? digest : null;
}

export function hasDigestConsents({ consent }: PrivacyProfile): boolean {
  return consent.external_ai && consent.newsletter;
}
