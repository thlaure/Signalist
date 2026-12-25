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
  fireEvent.change(screen.getByLabelText(/^Confirm password/), { target: { value: password } });
}

describe('Registration language and refusals', () => {
  it('sends the language chosen on the page', async () => {
    register.mockResolvedValue({});
    render(<MemoryRouter><RegisterPage /></MemoryRouter>);
    fillForm('abcdefgh');
    fireEvent.click(screen.getByRole('button', { name: 'Français' }));
    fireEvent.click(await screen.findByRole('button', { name: "S'inscrire" }));
    await waitFor(() =>
      expect(register).toHaveBeenCalledWith(expect.objectContaining({ locale: 'fr' }))
    );
  });

  it('refuses a short password before calling the server', () => {
    render(<MemoryRouter><RegisterPage /></MemoryRouter>);
    fillForm('short');
    fireEvent.click(screen.getByRole('button', { name: 'Sign up' }));
    expect(screen.getByRole('alert')).toHaveTextContent('at least 8 characters');
    expect(register).not.toHaveBeenCalled();
  });

  it('says when to try again after a 429', async () => {
    register.mockRejectedValue(problem('http-error', 429, 60));
    render(<MemoryRouter><RegisterPage /></MemoryRouter>);
    fillForm('abcdefgh');
    fireEvent.click(screen.getByRole('button', { name: 'Sign up' }));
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

    expect(screen.getByText('At least 8 characters. No digits or symbols required.')).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText(/^Email/), { target: { value: 'fixture@example.test' } });
    fireEvent.change(screen.getByLabelText(/^Password/), { target: { value: 'abcdefgh' } });
    fireEvent.change(screen.getByLabelText(/^Confirm password/), { target: { value: 'abcdefgh' } });
    fireEvent.click(screen.getByRole('button', { name: 'Sign up' }));

    expect(await screen.findByRole('heading', { name: 'Check your email' })).toBeInTheDocument();
    expect(register).toHaveBeenCalledExactlyOnceWith({ email: 'fixture@example.test', password: 'abcdefgh', locale: 'en' });
  });
});
