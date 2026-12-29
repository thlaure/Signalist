import { AxiosError, type InternalAxiosRequestConfig } from 'axios';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import i18n from '../i18n';
import { errorMessage } from '../lib/errors';
import apiClient from './client';

const originalAdapter = apiClient.defaults.adapter;

function answerWith(
  status: number,
  headers: Record<string, string> = {},
  data: unknown = {}
) {
  const adapter = vi.fn(async (config: InternalAxiosRequestConfig) => {
    const response = { status, statusText: '', headers, data, config };
    if (status >= 400) {
      throw new AxiosError('failed', undefined, config, null, response);
    }

    return response;
  });
  apiClient.defaults.adapter = adapter;

  return adapter;
}

describe('API client', () => {
  beforeEach(() => localStorage.setItem('auth_token', 'expired-token'));
  afterEach(() => {
    apiClient.defaults.adapter = originalAdapter;
  });

  it.each(['/unsubscribe', '/article-rating', '/auth/reset-password'])(
    'does not send the session to %s, which works signed out',
    async (url) => {
      const adapter = answerWith(200);
      await apiClient.post(url);
      expect(adapter.mock.calls[0][0].headers.Authorization).toBeUndefined();
    }
  );

  it('sends the session to the other endpoints', async () => {
    const adapter = answerWith(200);
    await apiClient.get('/sources');
    expect(adapter.mock.calls[0][0].headers.Authorization).toBe(
      'Bearer expired-token'
    );
  });

  it('says how long to wait after a 429', async () => {
    const problem = { type: 'https://x/problems/http-error', status: 429, detail: '' };
    answerWith(429, { 'retry-after': '90' }, problem);
    const error = await apiClient.post('/auth/login').catch((e: unknown) => e);
    expect(errorMessage(error, i18n.t)).toBe(
      'Too many attempts. Try again in 2 minutes.'
    );
  });

  it('still explains a 429 without details, as a proxy sends it', async () => {
    answerWith(429);
    const error = await apiClient.post('/auth/login').catch((e: unknown) => e);
    expect(errorMessage(error, i18n.t)).toMatch(/Wait a few minutes/);
  });
});
