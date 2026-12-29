import { act, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { beforeEach, expect, it, vi } from 'vitest';
import apiClient from '../../api/client';
import { readScreenState, saveScreenState, type Screen, type Screens } from '../../lib/screen';
import { makeDigest, makeProfile, mockGet, mockPost, problem, renderPage } from '../../test/app';
import AdaptableScreen from './AdaptableScreen';

const made = (overrides: Partial<Screen> = {}): Screen => ({
  id: 's1', requests: ['Group by site'], status: 'trial', code: 'return 1;', ...overrides,
});
const url = 'https://example.com/library';

function render(screens: Partial<Screens> | Error = {}, path = '/screen', canEdit = true) {
  const answers: Record<string, unknown> = {
    [path]: screens instanceof Error ? screens : { available: true, screen: null, trial: null, ...screens },
    '/user/profile': makeProfile(),
  };
  mockGet(answers);
  const teamId = path === '/screen' ? undefined : 'team-1';

  return {
    answers,
    ...renderPage(
      <AdaptableScreen digests={[makeDigest()]} teamId={teamId} canEdit={canEdit} heading={<h1>Today</h1>} intro={null}>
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
  fireEvent.click(screen.getByRole('button', { name: 'Keep this screen' }));
  await waitFor(() => expect(post).toHaveBeenCalledWith('/screen/trial/keep'));
  expect(await screen.findByText(/Screen changed: “Group by site”/)).toBeInTheDocument();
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

  say({ type: 'state', state: JSON.stringify({ read: [url] }) });
  await waitFor(() => expect(readScreenState('user-1:own')).toEqual({ read: [url] }));
  say({ type: 'shown', height: 500, missing: ['A new library opens', 'Made up'] });
  expect(screen.getByText('1 article isn’t shown on this screen')).toBeInTheDocument();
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

  expect(await screen.findByLabelText(/What do you want to change/)).toHaveValue('Group by site');
  expect(screen.getByText(/The AI couldn’t do it/)).toBeInTheDocument();
  expect(screen.getByText('original')).toBeInTheDocument();
  fireEvent.click(screen.getByRole('button', { name: 'Discard' }));
  await waitFor(() => expect(remove).toHaveBeenCalledWith('/screen/trial'));
});

it('falls back to the original screen when a kept one breaks', async () => {
  const post = mockPost();
  render({ screen: made({ status: 'kept' }) });
  await screen.findByTitle('Changed screen');

  say({ type: 'failed', error: 'boom' });

  expect(screen.getByText('original')).toBeInTheDocument();
  expect(post).not.toHaveBeenCalled();
  fireEvent.click(screen.getByRole('button', { name: 'Retry' }));
  expect(await screen.findByTitle('Changed screen')).toBeInTheDocument();
});

it('keeps the words when the server refuses them', async () => {
  vi.spyOn(apiClient, 'put').mockRejectedValue(problem('rate-limited', 429, 60));
  render();

  fireEvent.click(await screen.findByRole('button', { name: 'Change this screen' }));
  const field = screen.getByLabelText(/What do you want to change/);
  expect(field).toHaveFocus();
  fireEvent.change(field, { target: { value: 'Bigger' } });
  fireEvent.keyDown(field, { key: 'Enter' });

  expect(await screen.findByRole('alert')).toHaveTextContent('Try again in 1 minute');
  expect(field).toHaveValue('Bigger');
});

it('keeps showing the working trial while the next one is written', async () => {
  render({ trial: made({ status: 'pending', requests: ['Group by site', 'Bigger'] }) });

  expect(await screen.findByTitle('Changed screen')).toBeInTheDocument();
  expect(screen.getByLabelText(/What do you want to change/)).toHaveValue('Bigger');
  expect(screen.queryByRole('button', { name: 'Keep this screen' })).not.toBeInTheDocument();
});

it('leaves the notes of the kept screen alone during a trial', async () => {
  saveScreenState('user-1:own', '{"note":"mine"}');
  vi.spyOn(apiClient, 'delete').mockResolvedValue({});
  mockPost();
  render({ screen: made({ id: 's0', status: 'kept' }), trial: made() });
  const frame = await screen.findByTitle<HTMLIFrameElement>('Changed screen');
  const post = vi.spyOn(frame.contentWindow!, 'postMessage').mockImplementation(() => undefined);

  say({ type: 'ready' });
  expect(post.mock.calls[0][0]).toMatchObject({ state: { note: 'mine' } });
  say({ type: 'state', state: '{"note":"tried"}' });
  expect(readScreenState('user-1:own')).toEqual({ note: 'mine' });

  fireEvent.click(screen.getByRole('button', { name: 'Keep this screen' }));
  await waitFor(() => expect(readScreenState('user-1:own')).toEqual({ note: 'tried' }));
});

it('says when the changes could not load', async () => {
  render(new Error('down'));

  expect(await screen.findByText(/Screen changes aren’t loading/)).toBeInTheDocument();
  expect(screen.getByText('original')).toBeInTheDocument();
});

it('asks before it deletes the screen of a team', async () => {
  const remove = vi.spyOn(apiClient, 'delete').mockResolvedValue({});
  render({ screen: made({ status: 'kept' }) }, '/organizations/team-1/screen');

  fireEvent.click(await screen.findByRole('button', { name: 'Go back to the original screen' }));
  expect(remove).not.toHaveBeenCalled();
  const dialog = await screen.findByRole('dialog');
  fireEvent.click(within(dialog).getByRole('button', { name: 'Go back to the original screen' }));
  await waitFor(() => expect(remove).toHaveBeenCalledWith('/organizations/team-1/screen'));
});

it('lets readers of a team see its screen and the original, not change it', async () => {
  render({ screen: made({ status: 'kept' }) }, '/organizations/team-1/screen', false);

  expect(await screen.findByText(/Screen changed for the whole team/)).toBeInTheDocument();
  expect(screen.getAllByRole('button')).toHaveLength(1);
  fireEvent.click(screen.getByRole('button', { name: 'See the original screen' }));
  expect(screen.getByText('original')).toBeInTheDocument();
});

it('stays out of the way when no AI is set up', async () => {
  render({ available: false });

  expect(await screen.findByText('original')).toBeInTheDocument();
  expect(screen.queryByRole('button')).not.toBeInTheDocument();
});
