import '@testing-library/jest-dom/vitest';
import { configure } from '@testing-library/react';
import { afterEach, vi } from 'vitest';
import i18n from '../i18n';

// Pages load slowly when every test file runs at once.
configure({ asyncUtilTimeout: 5_000 });

afterEach(async () => {
  vi.restoreAllMocks();
  localStorage.clear();
  await i18n.changeLanguage('en');
});
