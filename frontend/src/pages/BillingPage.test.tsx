import { screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockGet, renderPage } from '../test/app';
import BillingPage from './BillingPage';

const free = {
  plan: 'free',
  status: 'none',
  canManage: false,
  offers: { free: 3, paid: 20 },
  limits: { feeds: 3 },
};

describe('BillingPage', () => {
  it('says the Premium price is not set while payment is not configured', async () => {
    mockGet({ '/billing': { ...free, configured: false } });
    renderPage(<BillingPage />);

    expect(await screen.findByRole('note')).toHaveTextContent(
      'The Premium price is not set yet'
    );
    expect(
      screen.getByRole('button', { name: 'Switch to Premium' })
    ).toBeDisabled();
  });

  it('opens the payment once it is configured', async () => {
    mockGet({ '/billing': { ...free, configured: true } });
    renderPage(<BillingPage />);

    expect(
      await screen.findByRole('button', { name: 'Switch to Premium' })
    ).toBeEnabled();
    expect(screen.queryByRole('note')).not.toBeInTheDocument();
  });
});
