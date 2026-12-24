import { describe, expect, it } from 'vitest';
import en from './locales/en.json';

const files = import.meta.glob<string>('../**/*.{ts,tsx}', {
  query: '?raw',
  import: 'default',
  eager: true,
});
const sources = new Map(
  Object.entries(files).map(([path, code]) => [
    new URL(path, 'file:///src/i18n/').pathname,
    code,
  ])
);

function resolveImport(from: string, target: string): string | undefined {
  const { pathname } = new URL(target, `file://${from}`);

  return ['.ts', '.tsx', '/index.ts']
    .map((suffix) => pathname + suffix)
    .find((path) => sources.has(path));
}

/** The files the app really loads: old pages without a route are left out. */
function reachableFrom(entry: string): Set<string> {
  const seen = new Set<string>();
  const queue = [entry];

  for (let path = queue.pop(); path; path = queue.pop()) {
    if (seen.has(path)) continue;
    seen.add(path);

    const code = sources.get(path) ?? '';
    for (const [, target] of code.matchAll(/(?:from|import\()\s*'(\.[^']+)'/g)) {
      const imported = resolveImport(path, target);
      if (imported) queue.push(imported);
    }
  }

  return seen;
}

function hasTranslation(key: string): boolean {
  const lookup = (path: string) =>
    path
      .split('.')
      .reduce<unknown>(
        (node, part) => (node as Record<string, unknown> | undefined)?.[part],
        en
      );

  return [key, `${key}_other`].some((path) => typeof lookup(path) === 'string');
}

/** Keys passed to t(), and keys kept in a constant: 'namespace.key'. */
function literalKeys(code: string): string[] {
  const namespaces = Object.keys(en).join('|');
  const direct = code.matchAll(/\bt\(\s*'([^']+)'/g);
  const stored = code.matchAll(new RegExp(`'((?:${namespaces})\\.[\\w.]+)'`, 'g'));

  return [...direct, ...stored].map(([, key]) => key);
}

describe('Translation keys used by the app', () => {
  const reachable = reachableFrom('/src/main.tsx');

  it('covers the pages behind the lazy routes', () => {
    expect(reachable).toContain('/src/pages/SettingsPage.tsx');
    expect(reachable).toContain('/src/components/Layout/Sidebar.tsx');
  });

  it('only uses keys that exist', () => {
    const missing = [...reachable].flatMap((path) =>
      literalKeys(sources.get(path) ?? '')
        .filter((key) => !hasTranslation(key))
        .map((key) => `${path}: ${key}`)
    );

    expect(missing).toEqual([]);
  });
});
