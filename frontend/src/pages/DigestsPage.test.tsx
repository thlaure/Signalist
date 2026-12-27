import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import i18n from '../i18n';
import {
  ACTIVATED,
  makeDigest,
  makeDigests,
  makeProfile,
  makeSource,
  makeSources,
  mockGet,
  mockPost,
  problem,
  renderPage,
} from '../test/app';
import DigestsPage from './DigestsPage';

const FIRST_BUTTON = 'Send my first email';

function answers(overrides: Record<string, unknown> = {}) {
  return {
    '/digests': makeDigests(),
    '/organizations': [{ id: 't1', name: 'The Devs', role: 'admin' }],
    '/organizations/invitations': [],
    '/screen': { available: false, screen: null, trial: null },
    '/sources': makeSources(),
    '/user/profile': makeProfile(),
    ...overrides,
  };
}

describe('Getting started', () => {
  it('shows a newcomer the three steps, with nothing turned on', async () => {
    mockGet(answers());
    renderPage(<DigestsPage />);

    expect(
      await screen.findByRole('heading', { name: 'Your first email in three steps' })
    ).toBeInTheDocument();
    expect(screen.getAllByRole('heading', { level: 2 })).toHaveLength(3);
    for (const consent of screen.getAllByRole('switch')) {
      expect(consent).not.toBeChecked();
    }
    expect(screen.getByRole('button', { name: FIRST_BUTTON })).toBeDisabled();
    expect(screen.getByText('Start by adding a site in step 1.')).toBeInTheDocument();
  });

  it('does not take the email of a team for the first personal one', async () => {
    const digest = makeDigest({ team: { id: 't1', name: 'The Devs' }, status: 'queued', items: [] });
    mockGet(answers({ '/digests': makeDigests({ items: [digest], canRequestFirst: true }), '/sources': makeSources(makeSource()), '/user/profile': makeProfile({ consent: ACTIVATED }) }));
    renderPage(<DigestsPage />);

    expect(await screen.findByRole('button', { name: FIRST_BUTTON })).toBeEnabled();
  });

  it('adds a site from its plain address', async () => {
    mockGet(answers());
    const post = mockPost();
    renderPage(<DigestsPage />);

    const address = await screen.findByLabelText(/Address of a site or a feed/);
    fireEvent.change(address, { target: { value: 'example.com' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add' }));

    await waitFor(() =>
      expect(post).toHaveBeenCalledWith('/sources', { url: 'https://example.com' })
    );
    await waitFor(() => expect(address).toHaveValue(''));
  });

  it('records each consent separately', async () => {
    mockGet(answers());
    const post = mockPost();
    renderPage(<DigestsPage />);

    fireEvent.click(await screen.findByRole('switch', { name: 'Send me the email' }));

    await waitFor(() =>
      expect(post).toHaveBeenCalledExactlyOnceWith('/user/consent', {
        purpose: 'newsletter',
        granted: true,
      })
    );
  });

  it.each([
    [
      'the consents are missing',
      { '/sources': makeSources(makeSource()) },
      'Turn on both settings in step 2.',
    ],
    [
      'the source is still being read',
      {
        '/sources': makeSources(makeSource({ lastFetchedAt: null })),
        '/user/profile': makeProfile({ consent: ACTIVATED }),
      },
      'We are reading your site. The button unlocks as soon as we are done.',
    ],
    [
      'the source cannot be read',
      {
        '/sources': makeSources(makeSource({ status: 'error', lastError: 'x' })),
        '/user/profile': makeProfile({ consent: ACTIVATED }),
      },
      'We cannot read your site. Try another address in step 1.',
    ],
  ])('keeps the button off and says why when %s', async (_, overrides, reason) => {
    mockGet(answers(overrides));
    renderPage(<DigestsPage />);

    expect(await screen.findByText(reason)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: FIRST_BUTTON })).toBeDisabled();
  });

  it('requests the first digest, then follows it to the result', async () => {
    const data = answers({
      '/digests': makeDigests({ canRequestFirst: true }),
      '/sources': makeSources(makeSource()),
      '/user/profile': makeProfile({ consent: ACTIVATED }),
    });
    const get = mockGet(data);
    const post = mockPost();
    const { unmount } = renderPage(<DigestsPage />);

    const button = await screen.findByRole('button', { name: FIRST_BUTTON });
    expect(button).toBeEnabled();
    data['/digests'] = makeDigests({
      items: [makeDigest({ kind: 'first', status: 'generating', items: [] })],
    });
    fireEvent.click(button);

    expect(
      await screen.findByText('The AI is summarizing your articles.')
    ).toBeInTheDocument();
    expect(post).toHaveBeenCalledExactlyOnceWith('/digests/first');
    expect(get).toHaveBeenCalledWith('/digests');
    unmount();

    data['/digests'] = makeDigests({ items: [makeDigest({ kind: 'first' })] });
    renderPage(<DigestsPage />);
    expect(
      await screen.findByText('The town library opens in March.')
    ).toBeInTheDocument();
    expect(screen.getByText(/Check your spam/)).toBeInTheDocument();
  });

  it('explains a refused request without showing the server detail', async () => {
    mockGet(
      answers({
        '/digests': makeDigests({ canRequestFirst: true }),
        '/sources': makeSources(makeSource()),
        '/user/profile': makeProfile({ consent: ACTIVATED }),
      })
    );
    mockPost(problem('conflict', 409));
    renderPage(<DigestsPage />);

    fireEvent.click(await screen.findByRole('button', { name: FIRST_BUTTON }));

    const alert = await screen.findByRole('alert');
    expect(alert).toHaveTextContent('We could not start your first email.');
    expect(alert).not.toHaveTextContent('internal English detail');
  });

  it.each([
    ['empty', /We found no recent article/],
    ['failed', /We could not write your summaries/],
  ])('says what to do when the first digest is %s', async (status, message) => {
    mockGet(
      answers({
        '/digests': makeDigests({
          items: [makeDigest({ kind: 'first', status, items: [] })],
        }),
        '/user/profile': makeProfile({ consent: ACTIVATED }),
      })
    );
    renderPage(<DigestsPage />);

    expect(await screen.findByText(message)).toBeInTheDocument();
    expect(
      screen.getByRole('heading', { name: 'Your first email in three steps' })
    ).toBeInTheDocument();
    expect(
      screen.queryByRole('button', { name: 'Try again now' })
    ).not.toBeInTheDocument();
  });

  it.each(['empty', 'failed'])(
    'lets the user ask again after a digest that is %s, when the server allows it',
    async (status) => {
      mockGet(
        answers({
          '/digests': makeDigests({
            canRequestFirst: true,
            items: [makeDigest({ status, items: [] })],
          }),
          '/sources': makeSources(makeSource()),
          '/user/profile': makeProfile({ consent: ACTIVATED }),
        })
      );
      const post = mockPost();
      renderPage(<DigestsPage />);

      fireEvent.click(
        await screen.findByRole('button', { name: 'Try again now' })
      );
      await waitFor(() => expect(post).toHaveBeenCalledWith('/digests/first'));
    }
  );

  it('keeps following a digest whose summaries are ready but not sent', async () => {
    mockGet(
      answers({
        '/digests': makeDigests({
          items: [makeDigest({ kind: 'first', status: 'sending' })],
        }),
      })
    );
    renderPage(<DigestsPage />);

    expect(await screen.findByText('Your email is on its way.')).toBeInTheDocument();
    expect(screen.getByText(/sometimes close to an hour/)).toBeInTheDocument();
  });

  it('leads to the sources when there is no room left', async () => {
    const sources = ['a', 'b', 'c'].map((id) => makeSource({ id }));
    mockGet(answers({ '/sources': makeSources(...sources) }));
    renderPage(<DigestsPage />);

    expect(
      await screen.findByText('You already have 3 sources. Delete one to add another.')
    ).toBeInTheDocument();
    expect(
      screen.getByRole('link', { name: 'Manage my sources' })
    ).toHaveAttribute('href', '/sources');
  });

  it('only shows the pause while the account is paused', async () => {
    mockGet(
      answers({
        '/user/profile': makeProfile({
          consent: ACTIVATED,
          processingRestricted: true,
        }),
      })
    );
    renderPage(<DigestsPage />);

    expect(await screen.findByText(/Your account is paused/)).toBeInTheDocument();
    expect(screen.queryByRole('switch')).not.toBeInTheDocument();
    expect(document.title).toBe('To read · Signalist');
  });
});

describe('Digest history', () => {
  const history = makeDigests({
    items: [
      makeDigest(),
      makeDigest({ id: 'digest-0', kind: 'first', period: '2026-12-16' }),
    ],
  });

  it('shows the last email in French, then the way to the older ones', async () => {
    await i18n.changeLanguage('fr');
    mockGet(
      answers({
        '/digests': history,
        '/user/profile': makeProfile({ consent: ACTIVATED }),
      })
    );
    renderPage(<DigestsPage />);

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Lundi 21 décembre' })
    ).toBeInTheDocument();
    expect(await screen.findByText('The town library opens in March.')).toBeInTheDocument();
    expect(
      screen.getByRole('link', { name: 'Ton premier mail, mercredi 16 décembre 2026' })
    ).toHaveAttribute('href', '/digests/digest-0');
    expect(screen.getByText(/résumé par une IA qui peut se tromper/)).toBeInTheDocument();
    expect(screen.getByText(/Prochain mail : lundi 28 décembre/)).toBeInTheDocument();
    expect(screen.queryByText(/2026-12-21/)).not.toBeInTheDocument();
  });

  it('folds an article marked as read, and remembers it', async () => {
    mockGet(answers({ '/digests': history }));
    const { unmount } = renderPage(<DigestsPage />);

    fireEvent.click(
      await screen.findByRole('button', { name: 'Mark as read: A new library opens' })
    );
    expect(screen.queryByText('The town library opens in March.')).not.toBeInTheDocument();
    unmount();

    renderPage(<DigestsPage />);
    fireEvent.click(
      await screen.findByRole('button', { name: 'Mark as unread: A new library opens' })
    );
    expect(screen.getByText('The town library opens in March.')).toBeInTheDocument();
  });

  it('leaves the emails of a team on its page, until one has left it', async () => {
    const from = (id: string, name: string) =>
      makeDigest({ id: `digest-${id}`, team: { id, name } });
    mockGet(
      answers({
        '/digests': makeDigests({
          items: [from('t1', 'The Devs'), from('t2', 'Old team'), makeDigest()],
        }),
      })
    );
    renderPage(<DigestsPage />);

    expect(await screen.findByRole('link', { name: /^Old team/ })).toHaveAttribute(
      'href',
      '/digests/digest-t2'
    );
    expect(screen.queryByRole('link', { name: /^The Devs/ })).not.toBeInTheDocument();
  });

  it('says what happened to an email with nothing to read', async () => {
    mockGet(
      answers({
        '/digests': makeDigests({
          items: [makeDigest({ id: 'new', status: 'failed', period: '2026-12-28', items: [] }), makeDigest()],
        }),
      })
    );
    renderPage(<DigestsPage />);

    expect(await screen.findByText(/Not sent: we c/)).toBeInTheDocument();
    expect(screen.getByRole('heading', { level: 1, name: 'Monday, December 21' })).toBeInTheDocument();
  });

  it('warns when delivery is off', async () => {
    mockGet(answers({ '/digests': history }));
    renderPage(<DigestsPage />);

    expect(await screen.findByText('Your emails are off.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Turn them on' })).toHaveAttribute('href', '/settings');
    expect(screen.queryByText(/Next email/)).not.toBeInTheDocument();
  });

  it('does not ask to turn anything on while the account is paused', async () => {
    mockGet(
      answers({
        '/digests': history,
        '/user/profile': makeProfile({ processingRestricted: true }),
      })
    );
    renderPage(<DigestsPage />);

    expect(await screen.findByText(/Your account is paused/)).toBeInTheDocument();
    expect(screen.queryByText(/Your emails are off/)).not.toBeInTheDocument();
    expect(screen.queryByRole('switch')).not.toBeInTheDocument();
  });

  it('offers a retry when loading fails', async () => {
    const data = answers({ '/digests': new Error('network') });
    mockGet(data);
    renderPage(<DigestsPage />);

    const retry = await screen.findByRole('button', { name: 'Retry' });
    data['/digests'] = history;
    fireEvent.click(retry);

    expect(
      await screen.findByRole('heading', { name: 'Monday, December 21' })
    ).toBeInTheDocument();
  });
});
