import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import apiClient from '../../api/client';
import { mockGet, mockPost, renderPage } from '../../test/app';
import AgentKeys from './AgentKeys';

const key = { id: 'k1', name: 'Claude', expiresAt: '2027-12-24T09:00:00+00:00', lastUsedAt: null };
const answer = (...items: object[]) => ({ '/user/agent-keys': { items, url: 'https://api.test/mcp/' } });

it('shows the command with the key once, ready to paste', async () => {
  mockGet(answer());
  const post = mockPost({ ...key, token: 'signalist_abc' });
  const { unmount } = renderPage(<AgentKeys />);

  fireEvent.change(await screen.findByLabelText(/Name of the agent/), { target: { value: 'Claude' } });
  fireEvent.click(screen.getByRole('button', { name: 'Create a key' }));

  expect(
    await screen.findByText(
      'claude mcp add --transport http signalist https://api.test/mcp/ --header "Authorization: Bearer signalist_abc"'
    )
  ).toBeInTheDocument();
  expect(post).toHaveBeenCalledWith('/user/agent-keys', { name: 'Claude' });

  unmount();
  renderPage(<AgentKeys />);
  await screen.findByLabelText(/Name of the agent/);
  expect(screen.queryByText(/signalist_abc/)).not.toBeInTheDocument();
});

it('confirms before deleting a key', async () => {
  mockGet(answer(key));
  const remove = vi.spyOn(apiClient, 'delete').mockResolvedValue({});
  renderPage(<AgentKeys />);

  expect(await screen.findByText(/Never used/)).toBeInTheDocument();
  fireEvent.click(screen.getByRole('button', { name: 'Delete the key Claude' }));
  expect(remove).not.toHaveBeenCalled();
  fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Delete' }));

  await waitFor(() => expect(remove).toHaveBeenCalledWith('/user/agent-keys/k1'));
});

it('stops at five keys', async () => {
  mockGet(answer(...['a', 'b', 'c', 'd', 'e'].map((id) => ({ ...key, id }))));
  renderPage(<AgentKeys />);

  expect(await screen.findByText(/You already have 5 keys/)).toBeInTheDocument();
  expect(screen.getByLabelText(/Name of the agent/)).toBeDisabled();
});
