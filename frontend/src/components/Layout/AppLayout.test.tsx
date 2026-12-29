import { fireEvent, screen, waitFor } from '@testing-library/react';
import { Route, Routes } from 'react-router-dom';
import { expect, it } from 'vitest';
import { makeProfile, mockGet, renderPage } from '../../test/app';
import AppLayout from './AppLayout';

it('lets keyboards skip the menu, and starts each new page at its content', async () => {
  mockGet({ '/organizations': [], '/user/profile': makeProfile() });
  renderPage(
    <Routes>
      <Route element={<AppLayout />}>
        <Route path="/digests" element={<h1>Emails</h1>} />
        <Route path="/settings" element={<h1>Settings page</h1>} />
      </Route>
    </Routes>,
    '/digests'
  );

  const main = screen.getByRole('main');
  expect(screen.getAllByRole('link')[0]).toHaveAttribute('href', `#${main.id}`);
  expect(main).not.toHaveFocus();

  fireEvent.click(screen.getByRole('link', { name: 'Settings' }));

  expect(await screen.findByRole('heading', { name: 'Settings page' })).toBeInTheDocument();
  await waitFor(() => expect(main).toHaveFocus());
});
