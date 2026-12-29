import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { beforeEach, describe, it, expect, vi } from 'vitest';
import { problem } from '../test/app';
import RegisterPage from './RegisterPage';

const { register } = vi.hoisted(() => ({ register: vi.fn() }));
vi.mock('../api/auth', () => ({ register }));

beforeEach(() => {
  register.mockReset();
});

function fillForm(password: string) {
  fireEvent.change(screen.getByLabelText(/^Email/), { target: { value: 'fixture@example.test' } });
  fireEvent.change(screen.getByLabelText(/^Password/), { target: { value: password } });
}

describe('Registration language and refusals', () => {
  it('sends the language chosen on the page', async () => {
    register.mockResolvedValue({});
    render(<MemoryRouter><RegisterPage /></MemoryRouter>);
    fillForm('abcdefgh');
    fireEvent.click(screen.getByRole('button', { name: 'Français' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Créer un compte' }));
    await waitFor(() =>
      expect(register).toHaveBeenCalledWith(expect.objectContaining({ locale: 'fr' }))
    );
  });

  it('shows a refused password under its field, not on top', async () => {
    register.mockRejectedValue(problem('http-error', 422, undefined, ['password']));
    render(<MemoryRouter><RegisterPage /></MemoryRouter>);
    fillForm('short');
    fireEvent.click(screen.getByRole('button', { name: 'Create an account' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('at least 8 characters');
    expect(screen.getByLabelText(/^Password/)).toHaveAccessibleDescription(/at least 8 characters/);
    expect(screen.queryByText(/Enter a full email address/)).not.toBeInTheDocument();
  });

  it('shows a refused address under its field, not on top', async () => {
    register.mockRejectedValue(problem('http-error', 422, undefined, ['email']));
    render(<MemoryRouter><RegisterPage /></MemoryRouter>);
    fillForm('abcdefgh');
    fireEvent.click(screen.getByRole('button', { name: 'Create an account' }));
    expect(await screen.findByText(/Enter a full email address/)).toBeInTheDocument();
    expect(screen.getByLabelText(/^Email/)).toHaveAccessibleDescription(/Enter a full email address/);
    fireEvent.change(screen.getByLabelText(/^Email/), { target: { value: 'other@example.test' } });
    expect(screen.queryByText(/Enter a full email address/)).not.toBeInTheDocument();
  });

  it('shows what was typed on demand', () => {
    render(<MemoryRouter><RegisterPage /></MemoryRouter>);
    fillForm('abcdefgh');
    const field = screen.getByLabelText(/^Password/);
    expect(field).toHaveAttribute('type', 'password');
    fireEvent.click(screen.getByRole('button', { name: 'Show password' }));
    expect(field).toHaveAttribute('type', 'text');
    fireEvent.click(screen.getByRole('button', { name: 'Hide password' }));
    expect(field).toHaveAttribute('type', 'password');
  });

  it('says what happens to the data, in the language of the page', () => {
    vi.stubEnv('VITE_SITE_URL', 'https://site.test/');
    render(<MemoryRouter><RegisterPage /></MemoryRouter>);
    expect(screen.getByRole('link', { name: 'Privacy' })).toHaveAttribute('href', 'https://site.test/privacy');
    vi.unstubAllEnvs();
  });

  it('says when to try again after a 429', async () => {
    register.mockRejectedValue(problem('http-error', 429, 60));
    render(<MemoryRouter><RegisterPage /></MemoryRouter>);
    fillForm('abcdefgh');
    fireEvent.click(screen.getByRole('button', { name: 'Create an account' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Try again in 1 minute.');
  });
});

describe('Registration password requirements', () => {
  it('explains the length requirement and accepts eight characters without extra complexity', async () => {
    register.mockResolvedValue({ message: 'Check your email.' });
    render(<MemoryRouter><Routes>
      <Route path="/" element={<RegisterPage />} />
      <Route path="/check-email" element={<h1>Check your email</h1>} />
    </Routes></MemoryRouter>);

    expect(screen.getByText('At least 8 characters.')).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText(/^Email/), { target: { value: 'fixture@example.test' } });
    fireEvent.change(screen.getByLabelText(/^Password/), { target: { value: 'abcdefgh' } });
    fireEvent.click(screen.getByRole('button', { name: 'Create an account' }));

    expect(await screen.findByRole('heading', { name: 'Check your email' })).toBeInTheDocument();
    expect(register).toHaveBeenCalledExactlyOnceWith({ email: 'fixture@example.test', password: 'abcdefgh', locale: 'en' });
  });
});
