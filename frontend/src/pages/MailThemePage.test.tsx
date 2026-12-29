import { fireEvent, screen, waitFor } from '@testing-library/react';
import { Route, Routes } from 'react-router-dom';
import { expect, it, vi } from 'vitest';
import apiClient from '../api/client';
import { DEFAULT_THEME } from '../lib/mailTheme';
import { mockGet, mockPost, problem, renderPage, SCHEDULE } from '../test/app';
import MailThemePage, { TeamMailThemePage } from './MailThemePage';

const teamAnswers = (role: string, ...others: object[]) => ({
  '/organizations': [{ id: 't1', name: 'The Devs', role, canManage: role === 'admin' }, ...others],
  '/organizations/t1': { id: 't1', name: 'The Devs', role, canManage: role === 'admin', memberLimit: 5, schedule: SCHEDULE, readingGoal: null, members: [], invitations: [] },
  '/organizations/t1/mail-theme': DEFAULT_THEME,
});

const renderTeam = () =>
  renderPage(
    <Routes>
      <Route path="/teams/:id/mail-theme" element={<TeamMailThemePage />} />
      <Route path="/teams/:id" element={<p>Emails of the team</p>} />
    </Routes>,
    '/teams/t1/mail-theme'
  );

it('previews the choices, then saves them', async () => {
  mockGet({ '/user/mail-theme': DEFAULT_THEME, '/organizations': [] });
  const post = mockPost({ html: '<p>Email</p>' });
  const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
  renderPage(<MailThemePage />);

  fireEvent.click(await screen.findByRole('radio', { name: 'Banner' }));
  fireEvent.click(screen.getByRole('button', { name: 'Green' }));
  fireEvent.change(screen.getByLabelText(/Name shown at the top/), { target: { value: 'North Workshop' } });
  const theme = { color: '#047857', style: 'band', name: 'North Workshop', logo: null };

  await waitFor(() =>
    expect(post).toHaveBeenLastCalledWith('/user/mail-theme/preview', theme, expect.anything())
  );
  const preview = await screen.findByTitle('Preview');
  expect(preview).toHaveAttribute('srcdoc', '<p>Email</p>');
  expect(preview).toHaveAttribute('sandbox', '');
  expect(put).not.toHaveBeenCalled();

  fireEvent.click(screen.getByRole('button', { name: 'Save' }));
  expect(await screen.findByText(/Appearance saved/)).toBeInTheDocument();
  expect(put).toHaveBeenCalledWith('/user/mail-theme', { ...theme, everyTeam: false });
});

it('goes back to the look of Signalist', async () => {
  mockGet({ '/user/mail-theme': { ...DEFAULT_THEME, style: 'cards' }, '/organizations': [] });
  mockPost({ html: '' });
  const remove = vi.spyOn(apiClient, 'delete').mockResolvedValue({});
  renderPage(<MailThemePage />);

  fireEvent.click(await screen.findByRole('button', { name: 'Go back to the original appearance' }));
  await waitFor(() => expect(screen.getByRole('radio', { name: 'Simple' })).toBeChecked());
  expect(remove).toHaveBeenCalledWith('/user/mail-theme');
});

it('offers one look for every team to someone who manages several', async () => {
  mockGet(teamAnswers('admin', { id: 't2', name: 'Sales', role: 'admin', canManage: true }));
  mockPost({ html: '' });
  const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
  renderTeam();

  fireEvent.click(await screen.findByRole('checkbox', { name: /every team where you’re an admin/ }));
  fireEvent.click(screen.getByRole('button', { name: 'Save' }));
  await waitFor(() =>
    expect(put).toHaveBeenCalledWith('/organizations/t1/mail-theme', { ...DEFAULT_THEME, everyTeam: true })
  );
});

it('says when the name is refused', async () => {
  mockGet(teamAnswers('admin'));
  mockPost({ html: '' });
  vi.spyOn(apiClient, 'put').mockRejectedValue(problem('validation-error', 422));
  renderTeam();

  fireEvent.click(await screen.findByRole('button', { name: 'Save' }));
  expect(await screen.findByRole('alert')).toHaveTextContent('without a link');
  expect(screen.queryByRole('checkbox')).not.toBeInTheDocument();
});

it('is only for the administrators of a team', async () => {
  mockGet(teamAnswers('curator'));
  renderTeam();

  expect(await screen.findByText('Emails of the team')).toBeInTheDocument();
});
