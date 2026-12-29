import { fireEvent, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockPost, problem, renderPage } from '../test/app';
import UnsubscribePage from './UnsubscribePage';

const LINK = '/unsubscribe?userId=user-1&signature=abc';

describe('UnsubscribePage', () => {
  it('waits for a click, then says how to come back', async () => {
    const post = mockPost({ unsubscribed: true });
    renderPage(<UnsubscribePage />, LINK);
    expect(post).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole('button', { name: 'Stop the emails' }));

    expect(await screen.findByRole('status')).toHaveTextContent('You won’t get these emails any more.');
    expect(post).toHaveBeenCalledWith('/unsubscribe', undefined, {
      params: { userId: 'user-1', signature: 'abc' },
    });
    expect(
      screen.getByRole('link', { name: 'Open settings' })
    ).toHaveAttribute('href', '/settings');
  });

  it('sends to the settings when the link is refused', async () => {
    mockPost(problem('invalid-unsubscribe-link', 400));
    renderPage(<UnsubscribePage />, LINK);
    fireEvent.click(screen.getByRole('button', { name: 'Stop the emails' }));

    expect(
      await screen.findByRole('link', { name: 'Open settings' })
    ).toHaveAttribute('href', '/settings');
  });

  it('keeps the button after a server failure, to try again', async () => {
    mockPost(problem('internal-error', 500));
    renderPage(<UnsubscribePage />, LINK);
    fireEvent.click(screen.getByRole('button', { name: 'Stop the emails' }));

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'The service is not responding.'
    );
    expect(screen.getByRole('button', { name: 'Stop the emails' })).toBeEnabled();
  });

  it('refuses an incomplete link without calling the server', () => {
    const post = mockPost();
    renderPage(<UnsubscribePage />, '/unsubscribe');

    expect(screen.getByRole('alert')).toBeInTheDocument();
    expect(post).not.toHaveBeenCalled();
  });
});
