import { fireEvent, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import apiClient from '../../api/client';
import * as schedules from '../../lib/schedule';
import { problem, renderPage, SCHEDULE } from '../../test/app';
import MailScheduleForm from './MailScheduleForm';

describe('MailScheduleForm', () => {
  beforeEach(() => {
    vi.spyOn(schedules, 'deviceTimezone').mockReturnValue('Europe/Paris');
  });
  afterEach(() => vi.restoreAllMocks());

  it('saves a new day at once, and shows the next email', async () => {
    const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
    renderPage(<MailScheduleForm schedule={SCHEDULE} />);

    expect(screen.getByRole('status')).toHaveTextContent(/Next email: Monday, December 28/);
    expect(screen.getByRole('option', { name: 'Monday' })).toHaveProperty('selected', true);
    expect(screen.getByRole('option', { name: /^8:00\sAM$/ })).toHaveProperty('selected', true);
    fireEvent.change(screen.getByRole('combobox', { name: 'Day' }), { target: { value: '5' } });

    await vi.waitFor(() =>
      expect(put).toHaveBeenCalledWith('/user/mail-schedule', {
        day: 5,
        hour: 8,
        timezone: 'Europe/Paris',
      })
    );
  });

  it('shows and saves the clock of the device when the schedule has another one', async () => {
    vi.mocked(schedules.deviceTimezone).mockReturnValue('America/New_York');
    const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
    renderPage(<MailScheduleForm schedule={SCHEDULE} teamId="t1" showNext={false} />);

    expect(screen.queryByRole('status')).not.toBeInTheDocument();
    expect(screen.getByRole('combobox', { name: 'Time' })).toHaveValue('2');
    fireEvent.change(screen.getByRole('combobox', { name: 'Day' }), { target: { value: '3' } });

    await vi.waitFor(() =>
      expect(put).toHaveBeenCalledWith('/organizations/t1/mail-schedule', {
        day: 3,
        hour: 2,
        timezone: 'America/New_York',
      })
    );
  });

  it('goes back to the saved choice after a failure', async () => {
    vi.spyOn(apiClient, 'put').mockRejectedValue(problem('internal-error', 500));
    renderPage(<MailScheduleForm schedule={SCHEDULE} />);
    fireEvent.change(screen.getByRole('combobox', { name: 'Day' }), { target: { value: '5' } });

    expect(await screen.findByRole('alert')).toHaveTextContent('The service is not responding.');
    expect(screen.getByRole('combobox', { name: 'Day' })).toHaveValue('1');
  });
});
