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
    mockGet({ '/billing': { ...free, canSubscribe: false } });
    renderPage(<PlanSection />);

    expect(await screen.findByText('Free, up to 3 active sites.')).toBeInTheDocument();
    expect(screen.queryByText(/Premium/)).not.toBeInTheDocument();
    expect(screen.queryByRole('button')).not.toBeInTheDocument();
  });

  it('opens the payment once it is configured', async () => {
    mockGet({ '/billing': { ...free, canSubscribe: true } });
    renderPage(<PlanSection />);

    expect(await screen.findByRole('button', { name: 'Upgrade to Premium' })).toBeEnabled();
    expect(screen.queryByRole('button', { name: 'Manage subscription' })).not.toBeInTheDocument();
  });

  it('lets a subscriber manage the plan, not buy it twice', async () => {
    mockGet({ '/billing': { ...free, plan: 'team', status: 'active', canSubscribe: false, canManage: true } });
    renderPage(<PlanSection />);

    expect(await screen.findByRole('button', { name: 'Manage subscription' })).toBeEnabled();
    expect(screen.queryByRole('button', { name: 'Upgrade to Premium' })).not.toBeInTheDocument();
  });
});
