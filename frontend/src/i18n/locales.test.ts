import { describe, expect, it } from 'vitest';
import en from './locales/en.json';
import fr from './locales/fr.json';

type Messages = { [key: string]: string | Messages };

function flatten(messages: Messages, prefix = ''): Record<string, string> {
  return Object.entries(messages).reduce<Record<string, string>>(
    (flat, [key, value]) =>
      typeof value === 'string'
        ? { ...flat, [prefix + key]: value }
        : { ...flat, ...flatten(value, `${prefix}${key}.`) },
    {}
  );
}

const variables = (text: string) => (text.match(/{{\w+}}/g) ?? []).sort();

describe('Translations', () => {
  const english = flatten(en);
  const french = flatten(fr);

  it('has the same keys in both languages', () => {
    expect(Object.keys(french).sort()).toEqual(Object.keys(english).sort());
  });

  it('uses the same variables in both languages', () => {
    for (const [key, text] of Object.entries(english)) {
      expect(variables(french[key]), key).toEqual(variables(text));
    }
  });

  it('always says "tu" in French', () => {
    const formal = Object.entries(french).filter(([, text]) =>
      /\b(vous|votre|vos|veuillez)\b/i.test(text)
    );

    expect(formal).toEqual([]);
  });
});
