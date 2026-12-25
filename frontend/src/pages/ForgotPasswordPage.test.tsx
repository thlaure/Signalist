import { fireEvent, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockPost, problem, renderPage } from '../test/app';
import ForgotPasswordPage from './ForgotPasswordPage';

function submit(email: string) {
  fireEvent.change(screen.getByLabelText(/Email address/), {
    target: { value: email },
  });
  fireEvent.click(screen.getByRole('button', { name: 'Send me the link' }));
}

describe('ForgotPasswordPage', () => {
  it('gives the same answer whether the account exists or not', async () => {
    const post = mockPost({ sent: true });
    renderPage(<ForgotPasswordPage />);
    expect(document.title).toBe('Forgot your password? · Signalist');
    submit('qa@example.test');

    expect(await screen.findByRole('status')).toHaveTextContent(
      'If qa@example.test has an account, a link is on its way.'
    );
    expect(post).toHaveBeenCalledWith('/auth/forgot-password', {
      email: 'qa@example.test',
    });
  });

  it('says when to try again after too many requests', async () => {
    mockPost(problem('http-error', 429, 600));
    renderPage(<ForgotPasswordPage />);
    submit('qa@example.test');

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Try again in 10 minutes.'
    );
  });
});
