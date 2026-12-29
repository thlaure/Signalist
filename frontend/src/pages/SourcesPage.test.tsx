import { act, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import apiClient from '../api/client';
import {
  ACTIVATED,
  makeProfile,
  makeSource,
  makeSources,
  mockGet,
  mockPost,
  problem,
  renderPage,
} from '../test/app';
import SourcesPage from './SourcesPage';

const activated = makeProfile({ consent: ACTIVATED });

describe('SourcesPage', () => {
  afterEach(() => {
    vi.useRealTimers();
  });

  it('accepts the address of a site', async () => {
    mockGet({ '/sources': makeSources(), '/user/profile': activated });
    const post = mockPost();
    renderPage(<SourcesPage />);

    fireEvent.change(await screen.findByLabelText(/Site address/), {
      target: { value: 'example.com' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Add' }));

    await waitFor(() =>
      expect(post).toHaveBeenCalledWith('/sources', { url: 'https://example.com' })
    );
  });

  it('refuses something that is not an address before calling the server', async () => {
    mockGet({ '/sources': makeSources(), '/user/profile': activated });
    const post = mockPost();
    renderPage(<SourcesPage />);

    fireEvent.change(await screen.findByLabelText(/Site address/), {
      target: { value: 'my blog' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Add' }));

    expect(
      await screen.findByText(/Enter the site address like this/)
    ).toBeInTheDocument();
    expect(screen.getByRole('alert')).toHaveTextContent('myblog.com');
    expect(post).not.toHaveBeenCalled();
  });

  it('explains a duplicate in plain words', async () => {
    mockGet({ '/sources': makeSources(), '/user/profile': activated });
    mockPost(problem('feed-url-already-exists', 409));
    renderPage(<SourcesPage />);

    fireEvent.change(await screen.findByLabelText(/Site address/), {
      target: { value: 'example.com' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Add' }));

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'This site is already in the list.'
    );
  });

  it('explains a source whose feed is already followed', async () => {
    mockGet({
      '/sources': makeSources(
        makeSource({ status: 'paused', errorCode: 'duplicate', lastError: 'This feed is already followed.' })
      ),
      '/user/profile': activated,
    });
    renderPage(<SourcesPage />);

    const row = await screen.findByRole('listitem');
    expect(within(row).getByText('Duplicate')).toBeInTheDocument();
    expect(within(row).getByRole('note')).toHaveTextContent(/You can delete this one/);
  });

  it('shows the state of each source and what to do about an error', async () => {
    mockGet({
      '/sources': makeSources(
        makeSource({ id: 'a', title: 'Fresh', lastFetchedAt: null }),
        makeSource({ id: 'b', title: 'Good' }),
        makeSource({ id: 'c', title: 'Broken', status: 'error', lastError: 'x' })
      ),
      '/user/profile': activated,
    });
    renderPage(<SourcesPage />);

    const [fresh, good, broken] = await screen.findAllByRole('listitem');
    expect(within(fresh).getByText('Looking for articles…')).toBeInTheDocument();
    expect(within(good).queryByText(/Looking for|Can’t be read|Inactive/)).not.toBeInTheDocument();
    expect(within(broken).getByRole('note')).toHaveTextContent(
      'No articles found at this address'
    );
  });

  it.each([
    ['no_feed', 'error', 'articles can’t be followed'],
    ['unreachable', 'error', 'The site isn’t responding.'],
    ['duplicate', 'paused', 'already follow this site'],
  ] as const)('explains the error %s', async (errorCode, status, message) => {
    mockGet({
      '/sources': makeSources(makeSource({ errorCode, status, lastError: 'x' })),
      '/user/profile': activated,
    });
    renderPage(<SourcesPage />);

    expect(await screen.findByRole('note')).toHaveTextContent(message);
  });

  it('shows the pause instead of the activation', async () => {
    mockGet({
      '/sources': makeSources(),
      '/user/profile': makeProfile({ processingRestricted: true }),
    });
    renderPage(<SourcesPage />);

    expect(await screen.findByText(/Your account is paused/)).toBeInTheDocument();
    expect(screen.queryByText(/To get the emails/)).not.toBeInTheDocument();
  });

  it('refreshes quickly until every source has been read', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const answers = {
      '/sources': makeSources(makeSource({ lastFetchedAt: null })),
      '/user/profile': activated,
    };
    const get = mockGet(answers);
    const sourceCalls = () =>
      get.mock.calls.filter(([url]) => url === '/sources').length;
    renderPage(<SourcesPage />);
    await screen.findByText('Looking for articles…');

    answers['/sources'] = makeSources(makeSource());
    await act(() => vi.advanceTimersByTimeAsync(3_100));
    await waitFor(() =>
      expect(screen.queryByText('Looking for articles…')).not.toBeInTheDocument()
    );

    const callsOnceRead = sourceCalls();
    await act(() => vi.advanceTimersByTimeAsync(10_000));
    expect(sourceCalls()).toBe(callsOnceRead);
  });

  it('links to the activation when the digest is off', async () => {
    mockGet({ '/sources': makeSources(), '/user/profile': makeProfile() });
    renderPage(<SourcesPage />);

    expect(
      await screen.findByText('To get the emails, turn on AI summaries and the Monday email.')
    ).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Open settings' })).toHaveAttribute(
      'href',
      '/settings'
    );
  });

  it('saves a source as soon as it is switched off', async () => {
    mockGet({
      '/sources': makeSources(makeSource({ id: 'a', title: 'a' }), makeSource({ id: 'b', title: 'b' })),
      '/user/profile': activated,
    });
    const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
    renderPage(<SourcesPage />);

    fireEvent.click(await screen.findByRole('switch', { name: 'Active: b' }));

    await waitFor(() =>
      expect(put).toHaveBeenCalledWith('/sources/selection', { ids: ['a'] })
    );
    expect(screen.queryByRole('button', { name: 'Save selection' })).not.toBeInTheDocument();
  });

  it('does not switch on more sources than the plan allows', async () => {
    const active = ['a', 'b', 'c'].map((id) => makeSource({ id, title: id }));
    mockGet({
      '/sources': makeSources(...active, makeSource({ id: 'd', title: 'd', status: 'paused' })),
      '/user/profile': activated,
    });
    renderPage(<SourcesPage />);

    expect(await screen.findByRole('switch', { name: 'Active: d' })).toBeDisabled();
    expect(screen.getByRole('switch', { name: 'Active: a' })).toBeEnabled();
    expect(screen.getByRole('link', { name: 'See plans' })).toHaveAttribute('href', '/settings#plan');
  });

  it('asks to choose sources after a downgrade', async () => {
    const sources = ['a', 'b', 'c', 'd'].map((id) => makeSource({ id, title: id }));
    mockGet({
      '/sources': { ...makeSources(...sources), selectionRequired: true },
      '/user/profile': activated,
    });
    const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
    renderPage(<SourcesPage />);

    const save = await screen.findByRole('button', { name: 'Save selection' });
    expect(save).toBeDisabled();
    fireEvent.click(screen.getByRole('switch', { name: 'Active: d' }));
    fireEvent.click(save);

    await waitFor(() =>
      expect(put).toHaveBeenCalledWith('/sources/selection', { ids: ['a', 'b', 'c'] })
    );
  });

  it('forgets a chosen source that someone else deletes meanwhile', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const sources = ['a', 'b', 'c', 'd', 'e'].map((id) => makeSource({ id, title: id }));
    const answers = {
      '/sources': { ...makeSources(...sources), selectionRequired: true },
      '/user/profile': activated,
    };
    mockGet(answers);
    const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
    renderPage(<SourcesPage />);

    fireEvent.click(await screen.findByRole('switch', { name: 'Active: d' }));
    fireEvent.click(screen.getByRole('switch', { name: 'Active: e' }));
    answers['/sources'] = { ...makeSources(...sources.slice(1)), selectionRequired: true };
    await act(() => vi.advanceTimersByTimeAsync(31_000));
    await waitFor(() =>
      expect(screen.queryByRole('switch', { name: 'Active: a' })).not.toBeInTheDocument()
    );
    fireEvent.click(screen.getByRole('button', { name: 'Save selection' }));

    await waitFor(() =>
      expect(put).toHaveBeenCalledWith('/sources/selection', { ids: ['b', 'c'] })
    );
  });

  it('confirms before deleting a source', async () => {
    mockGet({
      '/sources': makeSources(makeSource()),
      '/user/profile': activated,
    });
    const remove = vi.spyOn(apiClient, 'delete').mockResolvedValue({});
    renderPage(<SourcesPage />);

    fireEvent.click(
      await screen.findByRole('button', { name: 'Delete Example blog' })
    );
    expect(remove).not.toHaveBeenCalled();
    fireEvent.click(
      within(screen.getByRole('dialog')).getByRole('button', { name: 'Delete' })
    );

    await waitFor(() => expect(remove).toHaveBeenCalledWith('/sources/source-1'));
  });
});
