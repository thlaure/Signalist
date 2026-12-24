import { fireEvent, render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { expect, it, vi } from 'vitest';
import i18n from '../../i18n';
import Sidebar from './Sidebar';

const { logout } = vi.hoisted(() => ({ logout: vi.fn() }));
vi.mock('../../hooks/useAuth', () => ({ useAuth: () => ({ logout }) }));

it('names every page and the way out in the language of the user', async () => {
  await i18n.changeLanguage('fr');
  render(
    <MemoryRouter>
      <Sidebar
        drawerWidth={240}
        collapsedWidth={68}
        collapsed={false}
        onToggleCollapse={() => undefined}
        mobileOpen={false}
        onClose={() => undefined}
      />
    </MemoryRouter>
  );

  const links = screen.getAllByRole('link').map((link) => link.textContent);
  expect(links).toEqual(['Tes sources', 'Tes mails', 'Tes équipes', 'Ton offre', 'Réglages']);

  fireEvent.click(screen.getByRole('button', { name: 'Déconnexion' }));
  expect(logout).toHaveBeenCalledOnce();
});
