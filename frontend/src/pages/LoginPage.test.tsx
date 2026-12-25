import { render, screen, fireEvent } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { problem } from '../test/app';
import LoginPage from './LoginPage';

const { login } = vi.hoisted(() => ({ login: vi.fn() }));
vi.mock('../hooks/useAuth', () => ({ useAuth: () => ({ login }) }));

describe('LoginPage failure feedback', () => {
  beforeEach(() => { login.mockReset(); });

  it.each([500, 503])('hides internal server details for HTTP %i', async (status) => {
    login.mockRejectedValue(Object.assign(new Error('private database details'), {
      problem: { type: 'about:blank', status, detail: 'private database details' },
    }));
    render(<MemoryRouter><LoginPage /></MemoryRouter>);
    fireEvent.change(screen.getByLabelText(/Email/), { target: { value: 'qa@example.test' } });
    fireEvent.change(screen.getByLabelText(/Password/), { target: { value: 'test-only' } });
    fireEvent.click(screen.getByRole('button', { name: 'Sign in' }));
    expect(await screen.findByRole('alert')).not.toHaveTextContent('private database details');
    expect(login).toHaveBeenCalledOnce();
  });

  it.each([
    [problem('http-error', 429, 120), 'Try again in 2 minutes.'],
    [problem('invalid-credentials', 401), 'Wrong email address or password.'],
  ])('explains a refusal in plain words', async (error, message) => {
    login.mockRejectedValue(error);
    render(<MemoryRouter><LoginPage /></MemoryRouter>);
    fireEvent.change(screen.getByLabelText(/Email/), { target: { value: 'qa@example.test' } });
    fireEvent.change(screen.getByLabelText(/Password/), { target: { value: 'test-only' } });
    fireEvent.click(screen.getByRole('button', { name: 'Sign in' }));
    expect(await screen.findByRole('alert')).toHaveTextContent(message);
  });

  it('links to the password reset', () => {
    render(<MemoryRouter><LoginPage /></MemoryRouter>);
    expect(screen.getByRole('link', { name: 'Forgot your password?' })).toHaveAttribute('href', '/forgot-password');
  });
});
