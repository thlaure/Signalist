import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import apiClient from '../api/client';
import i18n from '../i18n';
import {
  ACTIVATED,
  makeDigest,
  makeDigests,
  makeProfile,
  makeSetup,
  makeSource,
  makeSources,
  mockGet,
  mockPost,
  problem,
  renderPage,
} from '../test/app';
import DigestsPage from './DigestsPage';

const FIRST_BUTTON = 'Get the first email';
const newcomer = makeSetup({ sources: 'todo', isMailOn: false, canRequest: false, blocker: 'source' });

function answers(overrides: Record<string, unknown> = {}) {
  return {
    '/digests': makeDigests({ setup: newcomer }),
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
    expect(screen.getByText('Add a site first.')).toBeInTheDocument();
  });

  it('shows an example of the email before anything is set up', async () => {
    mockGet(answers());
    const post = mockPost({ html: '<p>Email</p>' });
    renderPage(<DigestsPage />);

    fireEvent.click(await screen.findByRole('button', { name: 'See an example email' }));

    expect(await screen.findByTitle('Example email')).toHaveAttribute('srcdoc', '<p>Email</p>');
    expect(post).toHaveBeenCalledWith('/user/mail-theme/preview', expect.anything(), expect.anything());
  });

  it('adds a site from its plain address', async () => {
    mockGet(answers());
    const post = mockPost();
    renderPage(<DigestsPage />);

    const address = await screen.findByLabelText(/Site address/);
    fireEvent.change(address, { target: { value: 'example.com' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add' }));

    await waitFor(() =>
      expect(post).toHaveBeenCalledWith('/sources', { url: 'example.com' })
    );
    await waitFor(() => expect(address).toHaveValue(''));
  });

  it('records each consent separately', async () => {
    mockGet(answers());
    const post = mockPost();
    renderPage(<DigestsPage />);

    fireEvent.click(await screen.findByRole('switch', { name: 'Weekly email' }));

    await waitFor(() =>
      expect(post).toHaveBeenCalledExactlyOnceWith('/user/consent', {
        purpose: 'newsletter',
        granted: true,
      })
    );
  });

  it.each([
    ['source', 'Add a site first.'],
    ['readable_source', 'No articles were found on your site. Try another one.'],
    ['consent', 'Turn on summaries and the email first.'],
    ['reading', 'Reading your sites. This takes a moment.'],
    ['soon', 'Just a moment.'],
  ] as const)('keeps the button off and says why: %s', async (blocker, reason) => {
    const setup = makeSetup({ canRequest: false, blocker });
    mockGet(answers({ '/digests': makeDigests({ setup }) }));
    renderPage(<DigestsPage />);

    expect(await screen.findByText(reason)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: FIRST_BUTTON })).toBeDisabled();
  });

  it('requests the first digest, then follows it to the result', async () => {
    const data = answers({
      '/digests': makeDigests({ setup: makeSetup() }),
      '/sources': makeSources(makeSource()),
      '/user/profile': makeProfile(ACTIVATED),
    });
    const get = mockGet(data);
    const post = mockPost();
    const { unmount } = renderPage(<DigestsPage />);

    const button = await screen.findByRole('button', { name: FIRST_BUTTON });
    expect(button).toBeEnabled();
    data['/digests'] = makeDigests({
      setup: makeSetup({
        canRequest: false,
        blocker: 'soon',
        digest: makeDigest({ kind: 'first', status: 'generating', isInProgress: true, isReadable: false, items: [] }),
      }),
    });
    fireEvent.click(button);

    expect(
      await screen.findByText('The AI is summarizing your articles.')
    ).toBeInTheDocument();
    expect(screen.getByText('Summaries').closest('li')).toHaveAttribute('aria-current', 'step');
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
        '/digests': makeDigests({ setup: makeSetup() }),
        '/sources': makeSources(makeSource()),
        '/user/profile': makeProfile(ACTIVATED),
      })
    );
    mockPost(problem('conflict', 409));
    renderPage(<DigestsPage />);

    fireEvent.click(await screen.findByRole('button', { name: FIRST_BUTTON }));

    const alert = await screen.findByRole('alert');
    expect(alert).toHaveTextContent('The email wasn’t sent.');
    expect(alert).not.toHaveTextContent('internal English detail');
  });

  it.each([
    ['empty', /your sites have no recent articles/],
    ['failed', /The AI couldn’t write the summaries/],
  ])('says what to do when the first digest is %s', async (status, message) => {
    mockGet(
      answers({
        '/digests': makeDigests({
          setup: makeSetup({
            canRequest: false,
            blocker: 'soon',
            digest: makeDigest({ kind: 'first', status, isReadable: false, items: [] }),
          }),
        }),
        '/user/profile': makeProfile(ACTIVATED),
      })
    );
    renderPage(<DigestsPage />);

    expect(await screen.findByText(message)).toBeInTheDocument();
    expect(
      screen.getByRole('heading', { name: 'Your first email in three steps' })
    ).toBeInTheDocument();
    expect(
      screen.queryByRole('button', { name: 'Try again' })
    ).not.toBeInTheDocument();
  });

  it.each(['empty', 'failed'])(
    'lets the user ask again after a digest that is %s, when the server allows it',
    async (status) => {
      mockGet(
        answers({
          '/digests': makeDigests({
            setup: makeSetup({ digest: makeDigest({ status, isReadable: false, items: [] }) }),
          }),
          '/sources': makeSources(makeSource()),
          '/user/profile': makeProfile(ACTIVATED),
        })
      );
      const post = mockPost();
      renderPage(<DigestsPage />);

      fireEvent.click(
        await screen.findByRole('button', { name: 'Try again' })
      );
      await waitFor(() => expect(post).toHaveBeenCalledWith('/digests/first'));
    }
  );

  it('keeps following a digest whose summaries are ready but not sent', async () => {
    mockGet(
      answers({
        '/digests': makeDigests({
          setup: makeSetup({
            canRequest: false,
            blocker: 'soon',
            digest: makeDigest({ kind: 'first', status: 'sending', isInProgress: true, isReadable: false }),
          }),
        }),
      })
    );
    renderPage(<DigestsPage />);

    expect(await screen.findByText('Your email is being sent.')).toBeInTheDocument();
    expect(screen.getByText(/sometimes an hour/)).toBeInTheDocument();
  });

  it('leads to the sources when there is no room left', async () => {
    const sources = ['a', 'b', 'c'].map((id) => makeSource({ id }));
    mockGet(answers({ '/sources': makeSources(...sources) }));
    renderPage(<DigestsPage />);

    expect(
      await screen.findByText('You have 3 active sites, which is the maximum. Turn off or delete one to add another.')
    ).toBeInTheDocument();
    expect(
      screen.getByRole('link', { name: 'Manage sites' })
    ).toHaveAttribute('href', '/sources');
  });

  it('only shows the pause while the account is paused', async () => {
    mockGet(
      answers({
        '/digests': makeDigests({ nextRunAt: null }),
        '/user/profile': makeProfile({ ...ACTIVATED, processingRestricted: true, mail: 'paused' }),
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
        '/user/profile': makeProfile(ACTIVATED),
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

  it('folds an article marked as read, on every device', async () => {
    mockGet(answers({ '/digests': history }));
    const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
    renderPage(<DigestsPage />);

    fireEvent.click(
      await screen.findByRole('button', { name: 'Mark as read: A new library opens' })
    );
    fireEvent.click(
      await screen.findByRole('button', { name: 'Mark as unread: A new library opens' })
    );
    expect(await screen.findByText('The town library opens in March.')).toBeInTheDocument();
    expect(put.mock.calls).toEqual([
      ['/digests/digest-1/read', { url: 'https://example.com/library', isRead: true }],
      ['/digests/digest-1/read', { url: 'https://example.com/library', isRead: false }],
    ]);
  });

  it('marks an article as read when it is opened', async () => {
    mockGet(answers({ '/digests': history }));
    const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
    renderPage(<DigestsPage />);

    fireEvent.click(await screen.findByRole('link', { name: /A new library opens/ }));

    expect(await screen.findByRole('button', { name: /^Mark as unread/ })).toBeInTheDocument();
    expect(put).toHaveBeenCalledOnce();
  });

  it('takes an opinion on a read article, and takes it back on a second click', async () => {
    const [item] = makeDigest().items;
    mockGet(answers({ '/digests': makeDigests({ items: [makeDigest({ items: [{ ...item, isRead: true }] })] }) }));
    const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
    renderPage(<DigestsPage />);

    fireEvent.click(await screen.findByRole('button', { name: 'Useful' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Useful', pressed: true }));
    expect(await screen.findByRole('button', { name: 'Useful', pressed: false })).toBeInTheDocument();
    expect(put.mock.calls).toEqual([
      ['/digests/digest-1/rating', { url: item.url, isUseful: true }],
      ['/digests/digest-1/rating', { url: item.url, isUseful: null }],
    ]);
  });

  it('marks every article as read at once', async () => {
    const [item] = makeDigest().items;
    const items = [item, { ...item, title: 'Second', url: 'https://example.com/2' }];
    mockGet(answers({ '/digests': makeDigests({ items: [makeDigest({ items })] }) }));
    const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
    renderPage(<DigestsPage />);

    fireEvent.click(await screen.findByRole('button', { name: 'Mark all as read' }));

    expect(await screen.findAllByRole('button', { name: /^Mark as unread/ })).toHaveLength(2);
    expect(screen.queryByRole('button', { name: 'Mark all as read' })).not.toBeInTheDocument();
    expect(put).toHaveBeenCalledExactlyOnceWith('/digests/digest-1/read', { url: null, isRead: true });
  });

  it('takes back a mark the server refused', async () => {
    mockGet(answers({ '/digests': history }));
    vi.spyOn(apiClient, 'put').mockRejectedValue(new Error('network'));
    renderPage(<DigestsPage />);

    fireEvent.click(await screen.findByRole('button', { name: /^Mark as read/ }));

    await waitFor(() =>
      expect(screen.getByText('The town library opens in March.')).toBeInTheDocument()
    );
  });

  it('keeps the emails of a team one has left', async () => {
    const former = [makeDigest({ id: 'digest-t2', team: { id: 't2', name: 'Old team' } })];
    mockGet(answers({ '/digests': makeDigests({ items: [makeDigest()], former }) }));
    renderPage(<DigestsPage />);

    expect(await screen.findByRole('link', { name: /^Old team/ })).toHaveAttribute(
      'href',
      '/digests/digest-t2'
    );
  });

  it('says what happened to an email with nothing to read', async () => {
    mockGet(
      answers({
        '/digests': makeDigests({
          items: [makeDigest({ id: 'new', status: 'failed', isReadable: false, period: '2026-12-28', items: [] }), makeDigest()],
        }),
      })
    );
    renderPage(<DigestsPage />);

    expect(await screen.findByText(/Not sent: the AI/)).toBeInTheDocument();
    expect(screen.getByRole('heading', { level: 1, name: 'Monday, December 21' })).toBeInTheDocument();
  });

  it('warns when delivery is off', async () => {
    mockGet(answers({ '/digests': { ...history, nextRunAt: null } }));
    renderPage(<DigestsPage />);

    expect(await screen.findByText('To get the emails, turn on AI summaries and the weekly email.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Open settings' })).toHaveAttribute('href', '/settings');
    expect(screen.queryByText(/Next email/)).not.toBeInTheDocument();
  });

  it('does not ask to turn anything on while the account is paused', async () => {
    mockGet(
      answers({
        '/digests': history,
        '/user/profile': makeProfile({ processingRestricted: true, mail: 'paused' }),
      })
    );
    renderPage(<DigestsPage />);

    expect(await screen.findByText(/Your account is paused/)).toBeInTheDocument();
    expect(screen.queryByText(/To get the emails/)).not.toBeInTheDocument();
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
