import { fireEvent, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockPost, problem, renderPage } from '../test/app';
import ResetPasswordPage from './ResetPasswordPage';

const LINK = '/reset-password?userId=user-1&expiresAt=1798000000&signature=abc';

function submit(password: string, confirmation = password) {
  fireEvent.change(screen.getByLabelText(/^New password/), {
    target: { value: password },
  });
  fireEvent.change(screen.getByLabelText(/^Confirm password/), {
    target: { value: confirmation },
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

  it.each([
    ['short', 'short', 'at least 8 characters'],
    ['new-password', 'other-password', 'The passwords don’t match.'],
  ])('checks the password before sending it', (password, confirmation, message) => {
    const post = mockPost();
    renderPage(<ResetPasswordPage />, LINK);
    submit(password, confirmation);

    expect(screen.getByRole('alert')).toHaveTextContent(message);
    expect(post).not.toHaveBeenCalled();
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
