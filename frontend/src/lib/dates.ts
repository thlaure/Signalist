import { toLocale } from './locale';

function regionalLocale(language: string): string {
  return toLocale(language) === 'fr' ? 'fr-FR' : 'en-US';
}

/** A digest period is a calendar day ("2026-12-21"): it must not shift with the timezone. */
export function formatDay(day: string, language: string): string {
  const date = new Date(`${day}T00:00:00Z`);

  return new Intl.DateTimeFormat(regionalLocale(language), {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
  }).format(date);
}

/** The same day as the title of a page: "Lundi 21 décembre". */
export function formatDayTitle(day: string, language: string): string {
  const date = new Intl.DateTimeFormat(regionalLocale(language), {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    timeZone: 'UTC',
  }).format(new Date(`${day}T00:00:00Z`));

  return date.charAt(0).toUpperCase() + date.slice(1);
}

/** An instant, shown in the timezone of the user's device unless one is given. */
export function formatDateTime(
  instant: string,
  language: string,
  timeZone?: string
): string {
  return new Intl.DateTimeFormat(regionalLocale(language), {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    hour: 'numeric',
    minute: '2-digit',
    timeZone,
  }).format(new Date(instant));
}
