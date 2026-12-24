import type { Digest } from './digest';

export interface Screen {
  id: string;
  /** What was asked, oldest first. */
  requests: string[];
  status: 'pending' | 'trial' | 'failed' | 'kept';
  code: string | null;
}

export interface Screens {
  available: boolean;
  /** Replaces the original screen. Null for the original. */
  screen: Screen | null;
  /** Only its author sees it. */
  trial: Screen | null;
}

/** What the code of a screen gets. See the contract in OllamaScreenWriter.php. */
export interface ScreenArticle {
  title: string;
  source: string;
  summary: string;
  date: string;
  dateText: string;
  mail: string;
  mailTitle: string;
  team: string | null;
  url: string;
}

export type ScreenState = Record<string, unknown>;

export function screenArticles(
  digests: Digest[],
  titleOf: (digest: Digest) => string,
  formatDate: (day: string) => string
): ScreenArticle[] {
  return digests.flatMap((digest) =>
    digest.items.map(({ title, source, summary, url }) => ({
      title,
      source,
      summary,
      url,
      date: digest.period,
      dateText: formatDate(digest.period),
      mail: digest.id,
      mailTitle: titleOf(digest),
      team: digest.team?.name ?? null,
    }))
  );
}

const MAX_STATE_LENGTH = 100_000;

const stateKey = (scope: string) => `signalist:screen:${scope}`;
const openingKey = (screenId: string) => `signalist:screen-opening:${screenId}`;

/** Notes, stars and filters of a screen stay on this device. */
export function readScreenState(scope: string): ScreenState {
  try {
    const state: unknown = JSON.parse(localStorage.getItem(stateKey(scope)) ?? '{}');

    return state !== null && typeof state === 'object' && !Array.isArray(state)
      ? (state as ScreenState)
      : {};
  } catch {
    return {};
  }
}

export function saveScreenState(scope: string, state: ScreenState): void {
  try {
    const json = JSON.stringify(state);
    if (json.length <= MAX_STATE_LENGTH) localStorage.setItem(stateKey(scope), json);
  } catch {
    // No room left on this device: the screen still works until it closes.
  }
}

/** A screen that freezes the page leaves this mark, so it does not open by itself again. */
export function markOpening(screenId: string): void {
  try {
    localStorage.setItem(openingKey(screenId), '1');
  } catch {
    // Without storage there is no protection, but the screen works.
  }
}

export function unmarkOpening(screenId: string): void {
  localStorage.removeItem(openingKey(screenId));
}

export function hasFrozen(screenId: string): boolean {
  return localStorage.getItem(openingKey(screenId)) !== null;
}
