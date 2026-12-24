import { describe, expect, it } from 'vitest';
import { formatDateTime, formatDay } from './dates';

describe('Dates', () => {
  it('writes a digest day in the language of the user', () => {
    expect(formatDay('2026-12-21', 'fr')).toBe('lundi 21 décembre 2026');
    expect(formatDay('2026-12-21', 'en')).toBe('Monday, December 21, 2026');
  });

  it('shows an instant in the given timezone', () => {
    const instant = '2026-12-28T08:00:00+00:00';

    expect(formatDateTime(instant, 'fr', 'Europe/Paris')).toMatch(
      /lundi 28 décembre.*\b0?9:00/
    );
    expect(formatDateTime(instant, 'en', 'America/New_York')).toMatch(
      /Monday, December 28.*3:00\sAM/
    );
  });
});
