import { screen, within } from '@testing-library/react';
import { expect, it } from 'vitest';
import i18n from '../../i18n';
import { mockGet, renderPage } from '../../test/app';
import Header from './Header';

const teams = { '/organizations': [{ id: 't1', name: 'Les Devs', role: 'admin' }] };

const addresses = (name: string) =>
  within(screen.getByRole('navigation', { name }))
    .getAllByRole('link')
    .map((link) => [link.textContent, link.getAttribute('href')]);

it('stays on the same page when the user goes to a team', async () => {
  await i18n.changeLanguage('fr');
  mockGet(teams);
  renderPage(<Header />, '/sources');

  await screen.findByRole('link', { name: 'Les Devs' });
  expect(addresses('Moi ou une équipe')).toEqual([
    ['Moi', '/sources'],
    ['Les Devs', '/teams/t1/sources'],
    ['Nouvelle équipe', '/teams'],
  ]);
  expect(screen.getByRole('link', { name: 'Moi' })).toHaveAttribute('aria-current', 'page');
});

it('stays on the same team when the user changes page', async () => {
  mockGet(teams);
  renderPage(<Header />, '/teams/t1/members');

  expect(await screen.findByRole('link', { name: 'Les Devs' })).toHaveAttribute('aria-current', 'page');
  expect(addresses('Main navigation')).toEqual([
    ['To read', '/teams/t1'],
    ['Sources', '/teams/t1/sources'],
    ['Settings', '/settings'],
  ]);
});
