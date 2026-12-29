export type SourceErrorCode = 'no_feed' | 'refused' | 'unreachable' | 'duplicate';

export type SourceState = 'searching' | 'read' | 'error' | 'paused' | 'duplicate';

export interface Source {
  id: string;
  title: string;
  url: string;
  isActive: boolean;
  state: SourceState;
  errorCode: SourceErrorCode | null;
  /** Newest first, three at most. */
  latest: { title: string; url: string }[];
}

export interface Sources {
  items: Source[];
  limit: number;
  canAdd: boolean;
  /** For a source of the list: a paused one takes room in it, not in the emails. */
  canActivate: boolean;
  /** A bigger plan exists and can be bought. */
  canUpgrade: boolean;
  selectionRequired: boolean;
}

export interface DigestItem {
  title: string;
  url: string;
  source: string;
  summary: string;
  isRead: boolean;
  /** Null without an opinion. */
  isUseful: boolean | null;
}

export interface Digest {
  id: string;
  /** Null for the user's own digest. */
  team: { id: string; name: string } | null;
  kind: 'weekly' | 'first';
  period: string;
  status: string;
  isInProgress: boolean;
  /** Finished, with something to read. */
  isReadable: boolean;
  sentAt: string | null;
  items: DigestItem[];
  discardedCount: number;
}

/** An article that was compared with the others but is not in the email. */
export type DiscardedArticle = Pick<DigestItem, 'title' | 'url' | 'source'>;

/** What still prevents the first email. */
export type SetupBlocker = 'source' | 'readable_source' | 'consent' | 'reading' | 'soon';

/** The steps that lead to a first email. */
export interface Setup {
  isAiReady: boolean;
  sources: 'todo' | 'waiting' | 'problem' | 'done';
  isMailOn: boolean;
  digest: Digest | null;
  canRequest: boolean;
  blocker: SetupBlocker | null;
}

export interface TeamDigests {
  /** Newest first. */
  items: Digest[];
  /** Null for someone who gets no email. */
  nextRunAt: string | null;
}

export interface Digests extends TeamDigests {
  /** Emails of the teams this person has left. */
  former: Digest[];
  /** Null once there is something to read. */
  setup: Setup | null;
}

/** What the reader says about one article of a digest, or about all of them without an address. */
export interface ArticleMark {
  digestId: string;
  url: string | null;
  change: Partial<Pick<DigestItem, 'isRead' | 'isUseful'>>;
}

function markDigest(digest: Digest, { digestId, url, change }: ArticleMark): Digest {
  if (digest.id !== digestId) return digest;

  return {
    ...digest,
    items: digest.items.map((item) =>
      url === null || item.url === url ? { ...item, ...change } : item
    ),
  };
}

/** Shows a mark at once, in whatever the server sent. */
export function applyMark<Data extends Digest | TeamDigests | Digests>(
  data: Data,
  mark: ArticleMark
): Data {
  if ('isReadable' in data) return { ...data, ...markDigest(data, mark) };

  const markAll = (digests: Digest[]) => digests.map((digest) => markDigest(digest, mark));

  return {
    ...data,
    items: markAll(data.items),
    ...('former' in data && { former: markAll(data.former) }),
  };
}
