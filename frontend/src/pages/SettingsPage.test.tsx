import { render, screen, fireEvent } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { problem } from '../test/app';
import SettingsPage from './SettingsPage';

const { state, mutate, remove, logout } = vi.hoisted(() => ({ state: { hasFailed: false, removeError: null as unknown }, mutate: vi.fn(), remove: vi.fn(), logout: vi.fn() }));
vi.mock('../components/Agent/AgentKeys', () => ({ default: () => null }));
vi.mock('../components/Digest/MailScheduleForm', () => ({ default: () => null }));
vi.mock('../components/Settings/PlanSection', () => ({ default: () => null }));
vi.mock('../hooks/useAuth', () => ({ useAuth: () => ({ logout }) }));
vi.mock('../hooks/usePrivacy', () => ({ usePrivacy: () => ({
  profile: state.hasFailed ? { error: new Error('down'), isPending: false } : { data: { id: 'owner', email: 'owner@example.com', displayName: 'Owner', locale: 'en', processingRestricted: false, consent: { external_ai: false, newsletter: false } }, isPending: false },
  change: { mutate, isPending: false }, remove: { mutate: remove, reset: vi.fn(), error: state.removeError, isPending: false }, download: { mutateAsync: vi.fn(), isPending: false },
}) }));

describe('SettingsPage', () => {
  beforeEach(() => { vi.clearAllMocks(); state.hasFailed = false; state.removeError = null; });
  it('records explicit AI consent and processing restriction independently', () => {
    render(<SettingsPage />, { wrapper: MemoryRouter });
    fireEvent.click(screen.getByRole('switch', { name: 'AI summaries' }));
    expect(mutate).toHaveBeenCalledWith({ type: 'consent', purpose: 'external_ai', granted: true });
    fireEvent.click(screen.getByRole('switch', { name: 'Pause account' }));
    expect(mutate).toHaveBeenCalledWith({ type: 'restrict', restricted: true });
  });
  it('does not offer news that nobody sends', () => {
    render(<SettingsPage />, { wrapper: MemoryRouter });
    expect(screen.getAllByRole('switch')).toHaveLength(3);
  });
  it('saves the language on the account, so that emails follow', () => {
    render(<SettingsPage />, { wrapper: MemoryRouter });
    fireEvent.change(screen.getByRole('combobox', { name: /language/ }), { target: { value: 'fr' } });
    expect(mutate).toHaveBeenCalledWith({
      type: 'profile',
      displayName: 'Owner',
      locale: 'fr',
    });
  });
  it('lets people sign out, also when the profile cannot load', () => {
    state.hasFailed = true;
    render(<SettingsPage />, { wrapper: MemoryRouter });
    fireEvent.click(screen.getByRole('button', { name: 'Sign out' }));
    expect(logout).toHaveBeenCalledOnce();
  });
  it('requires confirmation and password before account deletion', () => {
    render(<SettingsPage />, { wrapper: MemoryRouter });
    expect(screen.queryByLabelText('Password')).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Delete account' }));
    const button = screen.getByRole('button', { name: 'Permanently delete account' });
    expect(button).toBeDisabled();
    fireEvent.change(screen.getByLabelText('Password'), { target: { value: 'confirmation' } });
    fireEvent.click(button);
    expect(remove).toHaveBeenCalledWith('confirmation', expect.anything());

    localStorage.setItem('signalist:screen:owner:own', '{}');
    localStorage.setItem('signalist:screen:other:own', '{}');
    remove.mock.calls[0][1].onSuccess();
    expect(logout).toHaveBeenCalledOnce();
    expect(localStorage.getItem('signalist:screen:owner:own')).toBeNull();
    expect(localStorage.getItem('signalist:screen:other:own')).toBe('{}');
  });
  it.each([
    ['http-error', 403, 'Wrong password.', true],
    ['active-subscription', 409, 'You still have an active subscription', false],
    ['last-administrator', 409, 'A team needs an admin', false],
  ])('gives the one cause of a refused deletion: %s', (slug, status, message, isUnderField) => {
    state.removeError = problem(slug, status);
    render(<SettingsPage />, { wrapper: MemoryRouter });
    fireEvent.click(screen.getByRole('button', { name: 'Delete account' }));
    expect(screen.getAllByRole('alert')).toHaveLength(1);
    expect(screen.getByRole('alert')).toHaveTextContent(message);
    const field = screen.getByLabelText('Password');
    if (isUnderField) expect(field).toHaveAccessibleDescription(message);
    else expect(field).not.toHaveAccessibleDescription();
  });
});
