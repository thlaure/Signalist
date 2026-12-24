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

    fireEvent.change(await screen.findByLabelText(/Address of a site or a feed/), {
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

    fireEvent.change(await screen.findByLabelText(/Address of a site or a feed/), {
      target: { value: 'my blog' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Add' }));

    expect(
      await screen.findByText(/does not look like a site address/)
    ).toBeInTheDocument();
    expect(screen.getByRole('alert')).toHaveTextContent('Check it and try again.');
    expect(post).not.toHaveBeenCalled();
  });

  it('explains a duplicate in plain words', async () => {
    mockGet({ '/sources': makeSources(), '/user/profile': activated });
    mockPost(problem('feed-url-already-exists', 409));
    renderPage(<SourcesPage />);

    fireEvent.change(await screen.findByLabelText(/Address of a site or a feed/), {
      target: { value: 'example.com' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Add' }));

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'You already added this address.'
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
    expect(within(row).getByText('Already followed')).toBeInTheDocument();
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
    expect(within(fresh).getByText('Looking for the feed…')).toBeInTheDocument();
    expect(within(good).getByText(/^Read on Thursday, December 24/)).toBeInTheDocument();
    expect(within(broken).getByRole('note')).toHaveTextContent(
      'We found no feed at this address'
    );
  });

  it.each([
    ['no_feed', 'error', 'This site has no RSS feed'],
    ['unreachable', 'error', 'The site did not answer.'],
    ['duplicate', 'paused', 'You already follow this feed'],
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
    expect(screen.queryByText(/is not on yet/)).not.toBeInTheDocument();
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
    await screen.findByText('Looking for the feed…');

    answers['/sources'] = makeSources(makeSource());
    await act(() => vi.advanceTimersByTimeAsync(3_100));
    expect(await screen.findByText(/^Read on/)).toBeInTheDocument();

    const callsOnceRead = sourceCalls();
    await act(() => vi.advanceTimersByTimeAsync(10_000));
    expect(sourceCalls()).toBe(callsOnceRead);
  });

  it('links to the activation when the digest is off', async () => {
    mockGet({ '/sources': makeSources(), '/user/profile': makeProfile() });
    renderPage(<SourcesPage />);

    expect(
      await screen.findByText('Your Monday email is not on yet.')
    ).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Turn it on' })).toHaveAttribute(
      'href',
      '/digests'
    );
  });

  it('asks to choose sources after a downgrade', async () => {
    const sources = ['a', 'b', 'c', 'd'].map((id) => makeSource({ id, title: id }));
    mockGet({
      '/sources': { ...makeSources(...sources), selectionRequired: true },
      '/user/profile': activated,
    });
    const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
    renderPage(<SourcesPage />);

    const save = await screen.findByRole('button', { name: 'Save my choice' });
    expect(save).toBeDisabled();
    fireEvent.click(screen.getByRole('checkbox', { name: 'Use d' }));
    fireEvent.click(save);

    await waitFor(() =>
      expect(put).toHaveBeenCalledWith('/sources/selection', { ids: ['a', 'b', 'c'] })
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
