import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import apiClient from '../api/client';
import type { Ticket } from '../lib/tickets';
import { makeProfile, mockGet, mockPost, problem, renderPage } from '../test/app';
import HelpPage from './HelpPage';

const ticket = (id: string, title: string, overrides: Partial<Ticket> = {}): Ticket => ({
  id,
  kind: 'bug',
  title,
  url: `https://github.example/${id}`,
  votes: 2,
  hasVoted: false,
  ...overrides,
});

const answers = (items: Ticket[], canOpen = true, canWrite = true) => ({
  '/tickets': { canOpen, canWrite, items },
  '/user/profile': makeProfile(),
});

const type = async (label: RegExp, value: string) =>
  fireEvent.change(await screen.findByLabelText(label), { target: { value } });

it('votes for a ticket, then takes the vote back', async () => {
  const data = answers([ticket('a', 'The email arrives twice')]);
  mockGet(data);
  const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
  const remove = vi.spyOn(apiClient, 'delete').mockResolvedValue({});
  renderPage(<HelpPage />);

  const vote = await screen.findByRole('button', { name: 'Me too: The email arrives twice' });
  expect(vote).toHaveAttribute('aria-pressed', 'false');
  data['/tickets'].items = [ticket('a', 'The email arrives twice', { votes: 3, hasVoted: true })];
  fireEvent.click(vote);

  expect(await screen.findByText('3 votes')).toBeInTheDocument();
  expect(put).toHaveBeenCalledWith('/tickets/a/vote');
  await waitFor(() => expect(vote).toBeEnabled());
  fireEvent.click(vote);
  await waitFor(() => expect(remove).toHaveBeenCalledWith('/tickets/a/vote'));
});

it('shows what looks the same before opening a ticket', async () => {
  const twice = ticket('a', 'The email arrives twice');
  const get = mockGet({ ...answers([twice, ticket('b', 'Dark mode')]), '/tickets/similar': [twice] });
  const post = mockPost();
  renderPage(<HelpPage />);

  expect(await screen.findByText(/public on GitHub/)).toBeInTheDocument();
  expect(screen.queryByText(/may already be reported/)).not.toBeInTheDocument();
  await type(/^Title/, 'Two emails arrive on Monday');
  const similar = (await screen.findByText(/may already be reported/)).parentElement as HTMLElement;
  expect(within(similar).getByText('The email arrives twice')).toBeInTheDocument();
  expect(get).toHaveBeenCalledWith(
    '/tickets/similar',
    expect.objectContaining({ params: { title: 'Two emails arrive on Monday' } })
  );

  fireEvent.click(screen.getByRole('radio', { name: 'Idea' }));
  await type(/Details/, 'One is enough');
  fireEvent.click(screen.getByRole('button', { name: 'Publish' }));

  expect(await screen.findByText(/^Saved\./)).toBeInTheDocument();
  expect(post).toHaveBeenCalledWith('/tickets', {
    kind: 'idea',
    title: 'Two emails arrive on Monday',
    body: 'One is enough',
  });
  expect(screen.getByLabelText(/Details/)).toHaveValue('');
});

it('keeps the words when the server refuses them', async () => {
  mockGet(answers([]));
  mockPost(problem('http-error', 429, 60));
  renderPage(<HelpPage />);

  await type(/Your message/, 'Hello');
  fireEvent.click(screen.getByRole('button', { name: 'Send message' }));

  expect(await screen.findByRole('alert')).toHaveTextContent('Try again in 1 minute');
  expect(screen.getByLabelText(/Your message/)).toHaveValue('Hello');
});

it('sends a private message and says where the answer goes', async () => {
  mockGet(answers([]));
  const post = mockPost();
  renderPage(<HelpPage />);

  await type(/Your message/, 'Hello');
  expect(await screen.findByText(/The reply will go to owner@example.test/)).toBeInTheDocument();
  fireEvent.click(screen.getByRole('button', { name: 'Send message' }));

  expect(await screen.findByText('Message sent.')).toBeInTheDocument();
  expect(post).toHaveBeenCalledWith('/contact', { message: 'Hello' });
});

it('hides what is not set up', async () => {
  mockGet(answers([], false, false));
  renderPage(<HelpPage />);

  expect(await screen.findByText(/isn’t available right now/)).toBeInTheDocument();
  expect(screen.queryByLabelText(/Details/)).not.toBeInTheDocument();
  expect(screen.queryByLabelText(/Your message/)).not.toBeInTheDocument();
});

it('shows a few tickets first, then all', async () => {
  mockGet(answers(Array.from({ length: 10 }, (_, index) => ticket(`${index}`, `Ticket ${index}`))));
  renderPage(<HelpPage />);

  expect(await screen.findByText('Ticket 7')).toBeInTheDocument();
  expect(screen.queryByText('Ticket 8')).not.toBeInTheDocument();
  fireEvent.click(screen.getByRole('button', { name: 'Show all (10)' }));
  expect(screen.getByText('Ticket 9')).toBeInTheDocument();
});
