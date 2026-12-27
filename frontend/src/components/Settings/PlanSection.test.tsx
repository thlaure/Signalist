import { screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockGet, renderPage } from '../../test/app';
import PlanSection from './PlanSection';

const free = {
  plan: 'free',
  status: 'none',
  canManage: false,
  offers: { free: 3, paid: 20 },
  limits: { feeds: 3 },
};

describe('PlanSection', () => {
  it('offers nothing that cannot be bought yet', async () => {
    mockGet({ '/billing': { ...free, configured: false } });
    renderPage(<PlanSection />);

    expect(await screen.findByText('Free, up to 3 active sources.')).toBeInTheDocument();
    expect(screen.queryByText(/Premium/)).not.toBeInTheDocument();
    expect(screen.queryByRole('button')).not.toBeInTheDocument();
  });

  it('opens the payment once it is configured', async () => {
    mockGet({ '/billing': { ...free, configured: true } });
    renderPage(<PlanSection />);

    expect(await screen.findByRole('button', { name: 'Switch to Premium' })).toBeEnabled();
    expect(screen.queryByRole('button', { name: 'Manage my subscription' })).not.toBeInTheDocument();
  });

  it('lets a subscriber manage the plan, not buy it twice', async () => {
    mockGet({ '/billing': { ...free, plan: 'team', status: 'active', canManage: true, configured: true } });
    renderPage(<PlanSection />);

    expect(await screen.findByRole('button', { name: 'Manage my subscription' })).toBeEnabled();
    expect(screen.queryByRole('button', { name: 'Switch to Premium' })).not.toBeInTheDocument();
  });
});
