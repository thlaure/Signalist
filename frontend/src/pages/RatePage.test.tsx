import { fireEvent, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockPost, problem, renderPage } from '../test/app';
import RatePage from './RatePage';

const LINK = '/rate?digest=digest-1&article=2&useful=1&signature=abc';
const RATING = { digest: 'digest-1', article: 2, isUseful: true, signature: 'abc' };

describe('RatePage', () => {
  it('saves the answer of the link, then lets people change it', async () => {
    const post = mockPost();
    renderPage(<RatePage />, LINK);

    expect(await screen.findByRole('status')).toHaveTextContent('this article was useful to you');
    expect(post).toHaveBeenCalledWith('/article-rating', RATING);

    fireEvent.click(screen.getByRole('button', { name: 'It was not for me after all' }));
    expect(await screen.findByText(/this article was not for you/)).toBeInTheDocument();
    expect(post).toHaveBeenLastCalledWith('/article-rating', { ...RATING, isUseful: false });
  });

  it('lets people try again after a server failure', async () => {
    mockPost(problem('internal-error', 500));
    renderPage(<RatePage />, LINK);
    expect(await screen.findByRole('button', { name: 'Try again' })).toBeEnabled();
  });

  it('explains a refused link', async () => {
    mockPost(problem('invalid-rating-link', 400));
    renderPage(<RatePage />, LINK);
    expect(await screen.findByRole('alert')).toHaveTextContent('This link doesn’t work.');
  });

  it('refuses an incomplete link without calling the server', () => {
    const post = mockPost();
    renderPage(<RatePage />, '/rate?digest=digest-1');
    expect(screen.getByRole('alert')).toBeInTheDocument();
    expect(post).not.toHaveBeenCalled();
  });
});
