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

const activated = makeProfile(ACTIVATED);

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
      expect(post).toHaveBeenCalledWith('/sources', { url: 'example.com' })
    );
  });

  it('says how to write an address the server refuses', async () => {
    mockGet({ '/sources': makeSources(), '/user/profile': activated });
    mockPost(problem('http-error', 422));
    renderPage(<SourcesPage />);

    fireEvent.change(await screen.findByLabelText(/Site address/), {
      target: { value: 'my blog' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Add' }));

    expect(
      await screen.findByText(/Enter the site address like this/)
    ).toBeInTheDocument();
    expect(screen.getByRole('alert')).toHaveTextContent('myblog.com');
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
        makeSource({ isActive: false, state: 'duplicate', errorCode: 'duplicate' })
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
        makeSource({ id: 'a', title: 'Fresh', state: 'searching' }),
        makeSource({ id: 'b', title: 'Good' }),
        makeSource({ id: 'c', title: 'Broken', state: 'error' })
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
    ['refused', 'error', 'doesn’t allow automatic reading'],
    ['unreachable', 'error', 'The site isn’t responding.'],
    ['duplicate', 'duplicate', 'already follow this site'],
  ] as const)('explains the error %s', async (errorCode, state, message) => {
    mockGet({
      '/sources': makeSources(makeSource({ errorCode, state })),
      '/user/profile': activated,
    });
    renderPage(<SourcesPage />);

    expect(await screen.findByRole('note')).toHaveTextContent(message);
  });

  it('shows the pause instead of the activation', async () => {
    mockGet({
      '/sources': makeSources(),
      '/user/profile': makeProfile({ processingRestricted: true, mail: 'paused' }),
    });
    renderPage(<SourcesPage />);

    expect(await screen.findByText(/Your account is paused/)).toBeInTheDocument();
    expect(screen.queryByText(/To get the emails/)).not.toBeInTheDocument();
  });

  it('refreshes quickly until every source has been read', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const answers = {
      '/sources': makeSources(makeSource({ state: 'searching' })),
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
      await screen.findByText('To get the emails, turn on AI summaries and the weekly email.')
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
      '/sources': {
        ...makeSources(...active, makeSource({ id: 'd', title: 'd', isActive: false, state: 'paused' })),
        canUpgrade: true,
      },
      '/user/profile': activated,
    });
    renderPage(<SourcesPage />);

    expect(await screen.findByRole('switch', { name: 'Active: d' })).toBeDisabled();
    expect(screen.getByRole('switch', { name: 'Active: a' })).toBeEnabled();
    expect(screen.getByRole('link', { name: 'See plans' })).toHaveAttribute('href', '/settings#plan');
  });

  it('offers no plan when none can be bought', async () => {
    const active = ['a', 'b', 'c'].map((id) => makeSource({ id, title: id }));
    mockGet({ '/sources': makeSources(...active), '/user/profile': activated });
    renderPage(<SourcesPage />);

    expect(await screen.findByText('3 of 3 active sites')).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'See plans' })).not.toBeInTheDocument();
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
    // A site being read keeps the list fresh.
    const sources = ['a', 'b', 'c', 'd', 'e'].map((id) => makeSource({ id, title: id, state: 'searching' }));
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
    await act(() => vi.advanceTimersByTimeAsync(3_100));
    await waitFor(() =>
      expect(screen.queryByRole('switch', { name: 'Active: a' })).not.toBeInTheDocument()
    );
    fireEvent.click(screen.getByRole('button', { name: 'Save selection' }));

    await waitFor(() =>
      expect(put).toHaveBeenCalledWith('/sources/selection', { ids: ['b', 'c'] })
    );
  });

  it('lets a paused source be switched on when no other can be added', async () => {
    mockGet({
      '/sources': {
        ...makeSources(makeSource({ isActive: false, state: 'paused' })),
        canAdd: false,
      },
      '/user/profile': activated,
    });
    renderPage(<SourcesPage />);

    expect(await screen.findByRole('switch', { name: 'Active: Example blog' })).toBeEnabled();
  });

  it('deletes a source at once, and offers to add it again', async () => {
    const answers = {
      '/sources': makeSources(makeSource()),
      '/user/profile': activated,
    };
    mockGet(answers);
    const post = mockPost();
    const remove = vi.spyOn(apiClient, 'delete').mockResolvedValue({});
    renderPage(<SourcesPage />);

    const button = await screen.findByRole('button', { name: 'Delete Example blog' });
    answers['/sources'] = makeSources();
    fireEvent.click(button);

    expect(await screen.findByText('Example blog has been deleted.')).toBeInTheDocument();
    expect(remove).toHaveBeenCalledWith('/sources/source-1');
    const addAgain = screen.getByRole('button', { name: 'Add it again' });
    expect(addAgain).toHaveFocus();
    fireEvent.click(addAgain);

    await waitFor(() => expect(screen.queryByText(/has been deleted/)).not.toBeInTheDocument());
    expect(post).toHaveBeenCalledWith('/sources', { url: 'https://example.com/feed' });
  });
});
