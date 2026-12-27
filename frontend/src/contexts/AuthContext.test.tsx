import { fireEvent, screen, waitFor } from '@testing-library/react';
import { AxiosError, type InternalAxiosRequestConfig } from 'axios';
import { useLocation } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import apiClient from '../api/client';
import App from '../App';
import { makeDigest, makeProfile, renderPage } from '../test/app';
import { AuthProvider } from './AuthContext';

const originalAdapter = apiClient.defaults.adapter;

/** Refuses everything until someone signs in again. */
async function expiredServer(config: InternalAxiosRequestConfig) {
  const answer = (status: number, data: unknown) => ({
    status,
    data,
    statusText: '',
    headers: {},
    config,
  });

  if (config.url === '/auth/login') return answer(200, { token: 'new' });
  if (config.headers.Authorization !== 'Bearer new') {
    throw new AxiosError('401', undefined, config, null, answer(401, {}));
  }

  if (config.url === '/user/profile') return answer(200, makeProfile());
  if (config.url === '/organizations') return answer(200, []);

  return answer(200, makeDigest());
}

function CurrentPath() {
  return <output aria-label="path">{useLocation().pathname}</output>;
}

describe('Expired session', () => {
  beforeEach(() => {
    localStorage.setItem('auth_token', 'old');
    apiClient.defaults.adapter = vi.fn(expiredServer);
  });
  afterEach(() => {
    apiClient.defaults.adapter = originalAdapter;
  });

  it('says why, then returns to the requested digest', async () => {
    renderPage(
      <AuthProvider>
        <App />
        <CurrentPath />
      </AuthProvider>,
      '/digests/digest-1'
    );

    expect(
      await screen.findByText('Your session has expired. Sign in again.')
    ).toBeInTheDocument();
    expect(screen.getByLabelText('path')).toHaveTextContent('/login');
    expect(localStorage.getItem('auth_token')).toBeNull();

    fireEvent.change(screen.getByLabelText(/Email address/), {
      target: { value: 'qa@example.test' },
    });
    fireEvent.change(screen.getByLabelText(/^Password/), {
      target: { value: 'test-only' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Sign in' }));

    await waitFor(() =>
      expect(screen.getByLabelText('path')).toHaveTextContent('/digests/digest-1')
    );
    expect(
      await screen.findByRole('link', { name: /A new library opens/ })
    ).toBeInTheDocument();
  });
});
