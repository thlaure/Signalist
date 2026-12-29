import { fireEvent, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockPost, problem, renderPage } from '../test/app';
import ResetPasswordPage from './ResetPasswordPage';

const LINK = '/reset-password?userId=user-1&expiresAt=1798000000&signature=abc';

function submit(password: string) {
  fireEvent.change(screen.getByLabelText(/^New password/), {
    target: { value: password },
  });
  fireEvent.click(screen.getByRole('button', { name: 'Save password' }));
}

describe('ResetPasswordPage', () => {
  it('saves the new password and leads to sign in', async () => {
    const post = mockPost({ reset: true });
    renderPage(<ResetPasswordPage />, LINK);
    submit('new-password');

    expect(await screen.findByRole('link', { name: 'Sign in' })).toHaveAttribute(
      'href',
      '/login'
    );
    expect(post).toHaveBeenCalledWith('/auth/reset-password', {
      userId: 'user-1',
      expiresAt: 1798000000,
      signature: 'abc',
      password: 'new-password',
    });
  });

  it('shows a refused password under its field', async () => {
    mockPost(problem('http-error', 422, undefined, ['password']));
    renderPage(<ResetPasswordPage />, LINK);
    submit('short');

    expect(await screen.findByRole('alert')).toHaveTextContent('at least 8 characters');
    expect(screen.getByLabelText(/^New password/)).toHaveAccessibleDescription(/at least 8/);
  });

  it('offers a new link when this one is refused', async () => {
    mockPost(problem('invalid-reset-link', 400));
    renderPage(<ResetPasswordPage />, LINK);
    submit('new-password');

    expect(
      await screen.findByRole('link', { name: 'Request a new link' })
    ).toHaveAttribute('href', '/forgot-password');
  });

  it('offers a new link when the address is incomplete', () => {
    renderPage(<ResetPasswordPage />, '/reset-password?userId=user-1');

    expect(screen.getByRole('alert')).toHaveTextContent('This link is incomplete.');
    expect(screen.queryByLabelText(/New password/)).not.toBeInTheDocument();
  });
});
