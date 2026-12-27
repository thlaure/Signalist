import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { Route, Routes } from 'react-router-dom';
import { describe, expect, it, vi } from 'vitest';
import apiClient from '../api/client';
import type { Team, TeamMember } from '../lib/team';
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
import InvitationPage from './InvitationPage';
import TeamMembersPage from './TeamMembersPage';
import TeamPage from './TeamPage';
import TeamSourcesPage from './TeamSourcesPage';
import TeamsPage from './TeamsPage';

const ana: TeamMember = { id: 'm1', name: 'Ana', email: 'ana@example.test', role: 'admin', isYou: true };
const bob: TeamMember = { id: 'm2', name: 'Bob', email: 'bob@example.test', role: 'curator', isYou: false };

function makeTeam(overrides: Partial<Team> = {}): Team {
  return { id: 't1', name: 'The Devs', role: 'admin', memberLimit: 5, members: [ana, bob], invitations: [], ...overrides };
}

function answers(team: unknown = makeTeam(), first: object = { canRequest: true, reason: null, recipients: 2 }) {
  return {
    '/digests': makeDigests(),
    '/organizations': [],
    '/organizations/t1/screen': { available: false, screen: null, trial: null },
    '/organizations/invitations': [],
    '/organizations/t1': team,
    '/organizations/t1/sources': makeSources(makeSource()),
    '/organizations/t1/digests/first': first,
    '/user/profile': makeProfile({ consent: ACTIVATED }),
  };
}

function renderApp(path: string) {
  return renderPage(
    <Routes>
      <Route path="/teams" element={<TeamsPage />} />
      <Route path="/teams/:id" element={<TeamPage />} />
      <Route path="/teams/:id/sources" element={<TeamSourcesPage />} />
      <Route path="/teams/:id/members" element={<TeamMembersPage />} />
      <Route path="/digests" element={<h1>Own emails</h1>} />
      <Route path="/invitations" element={<InvitationPage />} />
    </Routes>,
    path
  );
}

describe('Teams', () => {
  it('creates a team and opens it', async () => {
    mockGet(answers());
    const post = mockPost({ id: 't1', name: 'The Devs', role: 'admin' });
    renderApp('/teams');

    fireEvent.change(await screen.findByLabelText(/Name of the team/), { target: { value: ' The Devs ' } });
    fireEvent.click(screen.getByRole('button', { name: 'Create the team' }));

    expect(await screen.findByRole('heading', { name: 'The Devs' })).toBeInTheDocument();
    expect(post).toHaveBeenCalledWith('/organizations', { name: 'The Devs' });
  });

  it('shows an invitation to someone who lost the email', async () => {
    mockGet({ ...answers(), '/organizations/invitations': [{ id: 'i1', team: 'The Devs' }] });
    const post = mockPost({ id: 't1', name: 'The Devs', role: 'curator' });
    renderApp('/teams');

    fireEvent.click(await screen.findByRole('button', { name: 'Join' }));

    expect(await screen.findByRole('heading', { name: 'The Devs' })).toBeInTheDocument();
    expect(post).toHaveBeenCalledWith('/organizations/invitations/i1/accept', null, { params: {} });
  });

  it('joins from the link of the email', async () => {
    mockGet(answers());
    const post = mockPost({ id: 't1', name: 'The Devs', role: 'curator' });
    renderApp('/invitations?id=i1&signature=abc');

    fireEvent.click(await screen.findByRole('button', { name: 'Join' }));

    expect(await screen.findByRole('heading', { name: 'The Devs' })).toBeInTheDocument();
    expect(post).toHaveBeenCalledWith('/organizations/invitations/i1/accept', null, { params: { signature: 'abc' } });
  });

  it('adds a source to the team, not to the user', async () => {
    mockGet(answers());
    const post = mockPost();
    renderApp('/teams/t1/sources');

    fireEvent.change(await screen.findByLabelText(/Address of a site or a feed/), { target: { value: 'example.com' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add' }));

    await waitFor(() =>
      expect(post).toHaveBeenCalledWith('/organizations/t1/sources', { url: 'https://example.com' })
    );
  });

  it('invites someone, and says when the team is full', async () => {
    const data = answers();
    mockGet(data);
    const post = mockPost();
    renderApp('/teams/t1/members');

    fireEvent.change(await screen.findByLabelText(/Email address to invite/), { target: { value: 'eve@example.test' } });
    data['/organizations/t1'] = makeTeam({ memberLimit: 3, invitations: [{ id: 'i1', email: 'eve@example.test', role: 'curator' }] });
    fireEvent.click(screen.getByRole('button', { name: 'Invite' }));

    expect(await screen.findByText('Invitation pending')).toBeInTheDocument();
    expect(screen.getByText(/The team is full: 3 people/)).toBeInTheDocument();
    expect(post).toHaveBeenCalledWith('/organizations/t1/invitations', { email: 'eve@example.test', role: 'curator' });
  });

  it('confirms before removing someone, and explains the last admin rule', async () => {
    mockGet(answers());
    const remove = vi.spyOn(apiClient, 'delete').mockRejectedValue(problem('conflict', 409));
    renderApp('/teams/t1/members');

    fireEvent.click(await screen.findByRole('button', { name: 'Remove Bob' }));
    expect(remove).not.toHaveBeenCalled();
    fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Remove' }));

    expect(await screen.findByText(/needs at least one admin/)).toBeInTheDocument();
    expect(remove).toHaveBeenCalledWith('/organizations/t1/members/m2');
  });

  it('gives a reader nothing to change', async () => {
    const reader = makeTeam({ role: 'reader', members: [{ ...ana, name: '', email: null, isYou: false }, { ...bob, email: null, isYou: true, role: 'reader' }] });
    mockGet(answers(reader));

    const emails = renderApp('/teams/t1');
    expect(await screen.findByText(/No name, Bob/)).toBeInTheDocument();
    expect(screen.queryByRole('button')).not.toBeInTheDocument();
    emails.unmount();

    const sources = renderApp('/teams/t1/sources');
    expect(await screen.findByText('Example blog')).toBeInTheDocument();
    expect(screen.queryByRole('button')).not.toBeInTheDocument();
    expect(screen.queryByRole('switch')).not.toBeInTheDocument();
    sources.unmount();

    renderApp('/teams/t1/members');
    expect(await screen.findByText('No name')).toBeInTheDocument();
    expect(screen.getAllByRole('button').map((button) => button.textContent)).toEqual(['Leave the team']);
  });

  it('shows the last email of the team, not the one of the user', async () => {
    const data: Record<string, unknown> = answers(makeTeam(), { canRequest: false, reason: 'first-digest-already-exists', recipients: 2 });
    data['/digests'] = makeDigests({
      items: [makeDigest({ id: 'own', items: [] }), makeDigest({ team: { id: 't1', name: 'The Devs' }, period: '2026-12-14' })],
    });
    mockGet(data);
    renderApp('/teams/t1');

    expect(await screen.findByRole('heading', { level: 1, name: 'Monday, December 14' })).toBeInTheDocument();
    expect(await screen.findByText('The town library opens in March.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Manage and invite' })).toHaveAttribute('href', '/teams/t1/members');
  });

  it('asks for a name before the others see a nameless person', async () => {
    mockGet({ ...answers(), '/user/profile': makeProfile({ displayName: '' }) });
    const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
    mockPost({ id: 't1', name: 'The Devs', role: 'admin' });
    renderApp('/teams');

    fireEvent.change(await screen.findByLabelText('Name of the team'), { target: { value: 'The Devs' } });
    expect(screen.getByRole('button', { name: 'Create the team' })).toBeDisabled();
    fireEvent.change(screen.getByLabelText('Your name'), { target: { value: 'Ana' } });
    fireEvent.click(screen.getByRole('button', { name: 'Create the team' }));

    expect(await screen.findByRole('heading', { name: 'The Devs' })).toBeInTheDocument();
    expect(put).toHaveBeenCalledWith('/user/profile', { displayName: 'Ana', locale: undefined });
  });

  it('sends the first email of the team', async () => {
    mockGet(answers());
    const post = mockPost();
    renderApp('/teams/t1');

    expect(await screen.findByText(/It will go to 2 people/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Send the first email' }));

    expect(await screen.findByText(/We are on it/)).toBeInTheDocument();
    expect(post).toHaveBeenCalledWith('/organizations/t1/digests/first');
  });

  it.each([
    ['no-active-source', 'Add a source first.'],
    ['consent-required', 'Nobody has turned their emails on yet.'],
  ])('says why the first email cannot leave: %s', async (reason, message) => {
    mockGet(answers(makeTeam(), { canRequest: false, reason, recipients: 0 }));
    renderApp('/teams/t1');

    expect(await screen.findByText(message)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Send the first email' })).toBeDisabled();
  });

  it('says that no email will come, and where to turn them on', async () => {
    mockGet({ ...answers(), '/user/profile': makeProfile() });
    renderApp('/teams/t1');

    expect(await screen.findByRole('link', { name: 'Turn them on' })).toHaveAttribute('href', '/settings');
  });

  it('does not call an invitation dead when the team is only full', async () => {
    mockGet(answers());
    mockPost(problem('plan-limit-reached', 402));
    renderApp('/invitations?id=i1&signature=abc');

    fireEvent.click(await screen.findByRole('button', { name: 'Join' }));

    expect(await screen.findByText(/your invitation stays valid/)).toBeInTheDocument();
  });

  it('warns the last person before the team is deleted', async () => {
    mockGet(answers(makeTeam({ members: [ana] })));
    const post = mockPost();
    renderApp('/teams/t1/members');

    fireEvent.click(await screen.findByRole('button', { name: 'Leave the team' }));
    const dialog = screen.getByRole('dialog');
    expect(dialog).toHaveTextContent(/You are the last person/);
    fireEvent.click(within(dialog).getByRole('button', { name: 'Leave the team' }));

    expect(await screen.findByRole('heading', { name: 'Own emails' })).toBeInTheDocument();
    expect(post).toHaveBeenCalledWith('/organizations/t1/leave');
  });

  it('explains a team that is gone', async () => {
    mockGet(answers(problem('not-found', 404)));
    renderApp('/teams/t1');

    expect(await screen.findByText(/We could not find this team/)).toBeInTheDocument();
  });
});
