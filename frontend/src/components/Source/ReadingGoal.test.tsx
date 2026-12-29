import { fireEvent, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import apiClient from '../../api/client';
import { problem, renderPage } from '../../test/app';
import ReadingGoal from './ReadingGoal';

describe('ReadingGoal', () => {
  afterEach(() => vi.restoreAllMocks());

  it('saves the sentence of the reader', async () => {
    const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
    renderPage(<ReadingGoal goal="Trams" />);

    const field = screen.getByRole('textbox', { name: /What you’re looking for/ });
    expect(field).toHaveValue('Trams');
    fireEvent.change(field, { target: { value: 'Security flaws' } });
    fireEvent.click(screen.getByRole('button', { name: 'Save' }));

    expect(await screen.findByText(/^Saved/)).toBeInTheDocument();
    expect(put).toHaveBeenCalledExactlyOnceWith('/user/reading-goal', { goal: 'Security flaws' });
  });

  it('says when it is not saved, and keeps the text', async () => {
    const put = vi.spyOn(apiClient, 'put').mockRejectedValue(problem('internal-error', 500));
    renderPage(<ReadingGoal goal={null} teamId="t1" />);

    const field = screen.getByRole('textbox', { name: /What the team is looking for/ });
    fireEvent.change(field, { target: { value: 'Trams' } });
    fireEvent.click(screen.getByRole('button', { name: 'Save' }));

    expect(await screen.findByRole('alert')).toBeInTheDocument();
    expect(field).toHaveValue('Trams');
    expect(put).toHaveBeenCalledWith('/organizations/t1/reading-goal', { goal: 'Trams' });
  });

  it('only shows the goal of a team to those who do not manage it', () => {
    renderPage(<ReadingGoal goal="Trams" teamId="t1" canEdit={false} />);

    expect(screen.getByText('Trams')).toBeInTheDocument();
    expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
  });
});
