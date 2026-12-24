import { describe, expect, it } from 'vitest';
import { normalizeSourceUrl } from './sourceUrl';

describe('normalizeSourceUrl', () => {
  it.each([
    ['example.com', 'https://example.com'],
    ['  www.example.com/blog ', 'https://www.example.com/blog'],
    ['http://example.com/rss', 'http://example.com/rss'],
  ])('accepts %s', (input, expected) => {
    expect(normalizeSourceUrl(input)).toBe(expected);
  });

  it.each(['', 'my blog', 'example', 'ftp://example.com', 'javascript:alert(1)'])(
    'refuses "%s"',
    (input) => {
      expect(normalizeSourceUrl(input)).toBeNull();
    }
  );
});
