import { act, fireEvent, screen, waitFor } from '@testing-library/react';
import { beforeEach, expect, it, vi } from 'vitest';
import apiClient from '../../api/client';
import { markOpening, readScreenState, type Screen, type Screens } from '../../lib/screen';
import { makeDigest, makeProfile, mockGet, mockPost, renderPage } from '../../test/app';
import AdaptableScreen from './AdaptableScreen';

const made = (overrides: Partial<Screen> = {}): Screen => ({
  id: 's1', requests: ['Group by site'], status: 'trial', code: 'return 1;', ...overrides,
});
const url = 'https://example.com/library';

function render(screens: Partial<Screens> = {}, path = '/screen', canEdit = true) {
  const answers: Record<string, Screens> & Record<string, unknown> = {
    [path]: { available: true, screen: null, trial: null, ...screens },
    '/user/profile': makeProfile(),
  } as never;
  mockGet(answers);
  const teamId = path === '/screen' ? undefined : 'team-1';

  return {
    answers,
    ...renderPage(
      <AdaptableScreen digests={[makeDigest()]} teamId={teamId} canEdit={canEdit}>
        <p>original</p>
      </AdaptableScreen>
    ),
  };
}

/** Plays public/screen.js. */
function say(data: object, source?: Window) {
  const frame = screen.getByTitle<HTMLIFrameElement>('Changed screen');
  act(() => {
    window.dispatchEvent(new MessageEvent('message', { data, source: source ?? frame.contentWindow }));
  });
}

beforeEach(() => localStorage.clear());

it('sends the words, waits, then shows a trial that can be kept', async () => {
  const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
  const post = mockPost();
  const { answers } = render();

  fireEvent.click(await screen.findByRole('button', { name: 'Change this screen' }));
  fireEvent.click(screen.getByRole('button', { name: 'Group by site' }));
  answers['/screen'] = { available: true, screen: null, trial: made() };
  fireEvent.click(screen.getByRole('button', { name: 'Try it' }));

  expect(await screen.findByTitle('Changed screen')).toHaveAttribute('sandbox', 'allow-scripts');
  expect(put).toHaveBeenCalledWith('/screen/trial', { words: 'Group by site' });
  expect(screen.queryByText('original')).not.toBeInTheDocument();
  expect(screen.getByRole('status')).toHaveTextContent('Your trial is ready.');

  fireEvent.click(screen.getByRole('button', { name: 'See the current screen' }));
  expect(screen.getByText('original')).toBeInTheDocument();

  answers['/screen'] = { available: true, screen: made({ status: 'kept' }), trial: null };
  fireEvent.click(screen.getByRole('button', { name: 'Keep it' }));
  await waitFor(() => expect(post).toHaveBeenCalledWith('/screen/trial/keep'));
  expect(await screen.findByText(/You changed this screen: “Group by site”/)).toBeInTheDocument();
  expect(screen.getByRole('button', { name: 'Change this screen' })).toBeInTheDocument();
});

it('gives the frame its articles, and only opens links it was given', async () => {
  const open = vi.spyOn(window, 'open').mockReturnValue(null);
  render({ screen: made({ status: 'kept' }) });
  const frame = await screen.findByTitle<HTMLIFrameElement>('Changed screen');
  const post = vi.spyOn(frame.contentWindow!, 'postMessage').mockImplementation(() => undefined);

  say({ type: 'ready' });
  const sent = post.mock.calls[0][0] as { articles: object[] };
  expect(sent).toMatchObject({ code: 'return 1;', state: {}, locale: 'en' });
  expect(sent.articles[0]).toMatchObject({ title: 'A new library opens', url, mail: 'digest-1', team: null });

  say({ type: 'open', url }, window);
  say({ type: 'open', url: 'https://evil.test' });
  say({ type: 'open', url: 'javascript:alert(1)' });
  expect(open).not.toHaveBeenCalled();
  say({ type: 'open', url });
  expect(open).toHaveBeenCalledWith(url, '_blank', 'noopener,noreferrer');

  say({ type: 'state', state: { read: [url] } });
  await waitFor(() => expect(readScreenState('user-1:own')).toEqual({ read: [url] }));
  say({ type: 'shown', height: 500, missing: ['A new library opens'] });
  expect(screen.getByText('1 article does not show on this screen')).toBeInTheDocument();
  expect(frame).toHaveStyle({ height: '500px' });
});

it('sends the error of a trial back to the AI', async () => {
  const post = mockPost();
  render({ trial: made() });
  await screen.findByTitle('Changed screen');

  say({ type: 'failed', error: 'a is not defined' });

  await waitFor(() =>
    expect(post).toHaveBeenCalledWith('/screen/trial/failure', { id: 's1', error: 'a is not defined' })
  );
});

it('gives the words back when the AI fails', async () => {
  const remove = vi.spyOn(apiClient, 'delete').mockResolvedValue({});
  render({ trial: made({ status: 'failed', code: null }) });

  expect(await screen.findByLabelText(/Say what you want to change/)).toHaveValue('Group by site');
  expect(screen.getByText(/The AI could not write this screen/)).toBeInTheDocument();
  expect(screen.getByText('original')).toBeInTheDocument();
  fireEvent.click(screen.getByRole('button', { name: 'Drop it' }));
  await waitFor(() => expect(remove).toHaveBeenCalledWith('/screen/trial'));
});

it('falls back to the original screen when a kept one breaks', async () => {
  const post = mockPost();
  render({ screen: made({ status: 'kept' }) });
  await screen.findByTitle('Changed screen');

  say({ type: 'failed', error: 'boom' });

  expect(screen.getByText('original')).toBeInTheDocument();
  expect(post).not.toHaveBeenCalled();
  fireEvent.click(screen.getByRole('button', { name: 'Go back to the original screen' }));
});

it('does not open again a screen that froze the page', async () => {
  markOpening('s1');
  render({ screen: made({ status: 'kept' }) });
  await screen.findByTitle('Changed screen');
  say({ type: 'ready' });

  expect(await screen.findByText(/This changed screen does not work here/)).toBeInTheDocument();
  expect(screen.queryByTitle('Changed screen')).not.toBeInTheDocument();
  fireEvent.click(screen.getByRole('button', { name: 'Retry' }));

  const frame = await screen.findByTitle<HTMLIFrameElement>('Changed screen');
  const post = vi.spyOn(frame.contentWindow!, 'postMessage').mockImplementation(() => undefined);
  say({ type: 'ready' });
  expect(post).toHaveBeenCalled();
});

it('lets readers of a team see its screen, not change it', async () => {
  render({ screen: made({ status: 'kept' }) }, '/organizations/team-1/screen', false);

  expect(await screen.findByText(/The team changed this screen/)).toBeInTheDocument();
  expect(screen.queryByRole('button')).not.toBeInTheDocument();
});

it('stays out of the way when no AI is set up', async () => {
  const { answers } = render({ available: false });

  await waitFor(() => expect(answers).toBeDefined());
  expect(screen.getByText('original')).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: 'Change this screen' })).not.toBeInTheDocument();
});
