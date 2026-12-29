import { fireEvent, render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { describe, it, expect } from 'vitest';
import { mockPost, problem } from '../test/app';
import CheckEmailPage from './CheckEmailPage';

describe('CheckEmailPage', () => {
  it('renders the translated email emphasis instead of literal markup', () => {
    render(<MemoryRouter initialEntries={[{ pathname: '/check-email', state: { email: 'browser-qa@example.test' } }]}><CheckEmailPage /></MemoryRouter>);
    expect(screen.getByText('browser-qa@example.test').tagName).toBe('STRONG');
    expect(screen.getByText(/Click the link sent to/)).not.toHaveTextContent('<strong>');
  });

  it('does not promise an email to someone who already has an account', async () => {
    mockPost();
    render(<MemoryRouter initialEntries={[{ pathname: '/check-email', state: { email: 'qa@example.test' } }]}><CheckEmailPage /></MemoryRouter>);
    expect(screen.getByText(/If your account is already active, no email is sent/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Resend the email' }));
    expect(await screen.findByRole('status')).toHaveTextContent('If your address still needs confirming');
  });
  it('shows a refused resend instead of failing silently', async () => {
    mockPost(problem('http-error', 429, 300));
    render(<MemoryRouter initialEntries={[{ pathname: '/check-email', state: { email: 'qa@example.test' } }]}><CheckEmailPage /></MemoryRouter>);
    fireEvent.click(screen.getByRole('button', { name: 'Resend the email' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Try again in 5 minutes.');
  });
});
