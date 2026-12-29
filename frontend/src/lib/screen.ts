import type { Digest } from './digest';

export interface Screen {
  id: string;
  /** What was asked, oldest first. The last one gave this code, unless it is pending or failed. */
  requests: string[];
  status: 'pending' | 'trial' | 'failed' | 'kept';
  /** While pending or failed: the screen being changed. Null for the original. */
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

type ScreenState = Record<string, unknown>;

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

/** What people do in a trial stays apart, so that dropping it leaves their notes as they were. */
const trialOf = (scope: string) => `${scope}:trial`;

export function readTrialState(scope: string): ScreenState {
  return localStorage.getItem(stateKey(trialOf(scope))) === null
    ? readScreenState(scope)
    : readScreenState(trialOf(scope));
}

export function saveTrialState(scope: string, json: string): void {
  saveScreenState(trialOf(scope), json);
}

export function dropTrialState(scope: string): void {
  localStorage.removeItem(stateKey(trialOf(scope)));
}

export function keepTrialState(scope: string): void {
  const json = localStorage.getItem(stateKey(trialOf(scope)));
  if (json !== null) saveScreenState(scope, json);
  dropTrialState(scope);
}

export function saveScreenState(scope: string, json: string): void {
  if (json.length > MAX_STATE_LENGTH) return;
  try {
    localStorage.setItem(stateKey(scope), json);
  } catch {
    // No room left on this device: the screen still works until it closes.
  }
}

/** The account is gone: so is what people wrote in its screens. */
export function dropScreenStates(userId: string): void {
  Object.keys(localStorage)
    .filter((key) => key.startsWith(stateKey(`${userId}:`)))
    .forEach((key) => localStorage.removeItem(key));
}
