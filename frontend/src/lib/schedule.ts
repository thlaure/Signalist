import { toLocale } from './locale';

/** When a weekly email leaves. */
export interface DeliverySchedule {
  /** From 1, Monday, to 7. */
  day: number;
  hour: number;
  timezone: string;
}

export interface MailSchedule extends DeliverySchedule {
  nextRunAt: string;
}

export const DAYS = [1, 2, 3, 4, 5, 6, 7];
export const HOURS = Array.from({ length: 24 }, (_, hour) => hour);

/** January 1st, 2024 was a Monday. */
function format(day: number, hour: number, language: string, options: Intl.DateTimeFormatOptions) {
  return new Intl.DateTimeFormat(toLocale(language) === 'fr' ? 'fr-FR' : 'en-US', {
    ...options,
    timeZone: 'UTC',
  }).format(new Date(Date.UTC(2024, 0, day, hour)));
}

export function dayName(day: number, language: string): string {
  const name = format(day, 0, language, { weekday: 'long' });

  return name.charAt(0).toUpperCase() + name.slice(1);
}

export function hourName(hour: number, language: string): string {
  return format(1, hour, language, { hour: 'numeric', minute: '2-digit' });
}

/** The same moment of the week, as the clock of another place shows it. */
export function inTimezone(schedule: MailSchedule, timezone: string): DeliverySchedule {
  const { day, hour } = schedule;
  if (schedule.timezone === timezone) return { day, hour, timezone };

  const parts = new Intl.DateTimeFormat('en-US', {
    weekday: 'long',
    hour: 'numeric',
    hourCycle: 'h23',
    timeZone: timezone,
  }).formatToParts(new Date(schedule.nextRunAt));
  const read = (type: string) => parts.find((part) => part.type === type)?.value;

  return {
    day: DAYS.find((value) => dayName(value, 'en') === read('weekday')) ?? day,
    hour: Number(read('hour')),
    timezone,
  };
}

export function deviceTimezone(): string {
  return Intl.DateTimeFormat().resolvedOptions().timeZone;
}
