import type { Locale } from '../i18n/translations';

const appUrl = import.meta.env.PUBLIC_APP_URL || 'http://localhost:5173';

/** The app opens in the language of the page the visitor comes from. */
function appLink(path: string, locale: Locale): string {
  const url = new URL(path, appUrl);
  url.searchParams.set('lang', locale);

  return url.toString();
}

export function registrationUrl(locale: Locale): string {
  return appLink('/register', locale);
}

export function signInUrl(locale: Locale): string {
  return appLink('/login', locale);
}

export function homePath(locale: Locale): string {
  return locale === 'fr' ? '/fr/' : '/';
}
