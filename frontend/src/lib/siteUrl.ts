import type { Locale } from './locale';

/** Null when the public site is not set: a link that leads nowhere is worse than none. */
export function privacyUrl(locale: Locale): string | null {
  const site = import.meta.env.VITE_SITE_URL as string | undefined;

  return site ? `${site.replace(/\/$/, '')}${locale === 'fr' ? '/fr' : ''}/privacy` : null;
}
