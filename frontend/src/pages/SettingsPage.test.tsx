import { render, screen, fireEvent } from '@testing-library/react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import SettingsPage from './SettingsPage';

const { state, mutate, remove, logout } = vi.hoisted(() => ({ state: { hasFailed: false }, mutate: vi.fn(), remove: vi.fn(), logout: vi.fn() }));
vi.mock('../components/Agent/AgentKeys', () => ({ default: () => null }));
vi.mock('../components/Settings/PlanSection', () => ({ default: () => null }));
vi.mock('../hooks/useAuth', () => ({ useAuth: () => ({ logout }) }));
vi.mock('../hooks/usePrivacy', () => ({ usePrivacy: () => ({
  profile: state.hasFailed ? { error: new Error('down'), isPending: false } : { data: { id: 'owner', email: 'owner@example.com', displayName: 'Owner', locale: 'en', processingRestricted: false, consent: { external_ai: false, newsletter: false } }, isPending: false },
  change: { mutate, isPending: false }, remove: { mutate: remove, isPending: false }, download: { mutateAsync: vi.fn(), isPending: false },
}) }));

describe('SettingsPage', () => {
  beforeEach(() => { vi.clearAllMocks(); state.hasFailed = false; });
  it('records explicit AI consent and processing restriction independently', () => {
    render(<SettingsPage />);
    fireEvent.click(screen.getByRole('switch', { name: 'Let an AI summarize my articles' }));
    expect(mutate).toHaveBeenCalledWith({ type: 'consent', purpose: 'external_ai', granted: true });
    fireEvent.click(screen.getByRole('switch', { name: 'Pause my account' }));
    expect(mutate).toHaveBeenCalledWith({ type: 'restrict', restricted: true });
  });
  it('does not offer news that nobody sends', () => {
    render(<SettingsPage />);
    expect(screen.getAllByRole('switch')).toHaveLength(3);
  });
  it('saves the language on the account, so that emails follow', () => {
    render(<SettingsPage />);
    fireEvent.change(screen.getByRole('combobox', { name: /^Language/ }), { target: { value: 'fr' } });
    expect(mutate).toHaveBeenCalledWith({
      type: 'profile',
      displayName: 'Owner',
      locale: 'fr',
    });
  });
  it('lets people sign out, also when the profile cannot load', () => {
    state.hasFailed = true;
    render(<SettingsPage />);
    fireEvent.click(screen.getByRole('button', { name: 'Sign out' }));
    expect(logout).toHaveBeenCalledOnce();
  });
  it('requires confirmation and password before account deletion', () => {
    render(<SettingsPage />);
    expect(screen.queryByLabelText('Current password')).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Delete my account' }));
    const button = screen.getByRole('button', { name: 'Permanently delete my account' });
    expect(button).toBeDisabled();
    fireEvent.change(screen.getByLabelText('Current password'), { target: { value: 'confirmation' } });
    fireEvent.click(button);
    expect(remove).toHaveBeenCalledWith('confirmation', { onSuccess: logout });
  });
});
