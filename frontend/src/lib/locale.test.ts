import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { detectLocale } from './locale';

describe('detectLocale', () => {
  beforeEach(() => localStorage.clear());
  afterEach(() => window.history.replaceState(null, '', '/'));

  it('follows the browser on a first visit', () => {
    vi.spyOn(navigator, 'language', 'get').mockReturnValue('fr-CA');
    expect(detectLocale()).toBe('fr');
  });

  it('falls back to English for other languages', () => {
    vi.spyOn(navigator, 'language', 'get').mockReturnValue('de-DE');
    expect(detectLocale()).toBe('en');
  });

  it('prefers the last choice, then the language asked by the link', () => {
    localStorage.setItem('language', 'fr');
    expect(detectLocale()).toBe('fr');

    window.history.replaceState(null, '', '/register?lang=en');
    expect(detectLocale()).toBe('en');
  });
});
