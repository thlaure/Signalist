import { waitFor } from '@testing-library/react';
import { expect, it } from 'vitest';
import i18n from '../i18n';
import { makeProfile, mockGet, renderPage } from '../test/app';
import { useAccountLocale } from './useAccountLocale';

function Probe() {
  useAccountLocale();

  return null;
}

it('switches the app to the language saved on the account', async () => {
  mockGet({ '/user/profile': makeProfile({ locale: 'fr' }) });
  renderPage(<Probe />);

  await waitFor(() => expect(i18n.language).toBe('fr'));
  expect(document.documentElement.lang).toBe('fr');
  expect(localStorage.getItem('language')).toBe('fr');
});
