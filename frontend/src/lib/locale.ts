export type Locale = 'en' | 'fr';

export const LANGUAGE_STORAGE_KEY = 'language';

export function toLocale(language: string | null | undefined): Locale | null {
  const code = language?.slice(0, 2).toLowerCase();

  return code === 'en' || code === 'fr' ? code : null;
}

/** `?lang=` (links from the landing page) wins, then the last choice, then the browser. */
export function detectLocale(): Locale {
  const requested = new URLSearchParams(window.location.search).get('lang');

  return (
    toLocale(requested) ??
    toLocale(localStorage.getItem(LANGUAGE_STORAGE_KEY)) ??
    toLocale(navigator.language) ??
    'en'
  );
}
