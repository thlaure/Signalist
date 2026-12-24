import { fireEvent, screen, waitFor } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import apiClient from '../../api/client';
import { mockGet, mockPost, renderPage } from '../../test/app';
import RecipeEditor from './RecipeEditor';

const recipe = { words: 'No politics, 4 at most', maxArticles: 4, avoid: ['politics'], prefer: [], style: 'short' };
const ready = {
  words: recipe.words,
  status: 'ready',
  recipe,
  preview: {
    items: [{ title: 'A new library opens', url: 'https://example.com/library', source: 'Example blog', summary: 'It opens in March.' }],
    leftOut: ['The election'],
  },
};

it('tries the words, shows what was understood, then keeps it', async () => {
  const answers = { '/digests/recipe': { recipe: null, draft: null } as object };
  mockGet(answers);
  const put = vi.spyOn(apiClient, 'put').mockResolvedValue({});
  const post = mockPost();
  renderPage(<RecipeEditor />);

  fireEvent.change(await screen.findByLabelText(/What do you want to change/), { target: { value: ' No politics, 4 at most ' } });
  answers['/digests/recipe'] = { recipe: null, draft: ready };
  fireEvent.click(screen.getByRole('button', { name: 'See what it looks like' }));

  expect(await screen.findByText('Left out: politics')).toBeInTheDocument();
  expect(put).toHaveBeenCalledWith('/digests/recipe/draft', { words: 'No politics, 4 at most' });
  expect(screen.getByText('4 articles at most')).toBeInTheDocument();
  expect(screen.getByRole('link', { name: 'A new library opens' })).toBeInTheDocument();
  expect(screen.getByText('The election')).toBeInTheDocument();

  answers['/digests/recipe'] = { recipe, draft: null };
  fireEvent.click(screen.getByRole('button', { name: 'Keep it' }));
  expect(await screen.findByRole('button', { name: 'Back to the normal email' })).toBeInTheDocument();
  expect(post).toHaveBeenCalledWith('/digests/recipe/draft/keep');
});

it('drops a trial and goes back to the normal email', async () => {
  mockGet({ '/organizations/t1/digests/recipe': { recipe, draft: ready } });
  const remove = vi.spyOn(apiClient, 'delete').mockResolvedValue({});
  renderPage(<RecipeEditor teamId="t1" />);

  fireEvent.click(await screen.findByRole('button', { name: 'Drop it' }));
  await waitFor(() => expect(remove).toHaveBeenCalledWith('/organizations/t1/digests/recipe/draft'));
  fireEvent.click(screen.getByRole('button', { name: 'Back to the normal email' }));
  await waitFor(() => expect(remove).toHaveBeenCalledWith('/organizations/t1/digests/recipe'));
});

it.each([
  ['pending', /It takes about a minute/],
  ['failed', /Your email has not changed/],
  ['not_understood', /We found nothing to set/],
])('says where a trial is: %s', async (status, message) => {
  mockGet({ '/digests/recipe': { recipe: null, draft: { words: 'x', status } } });
  renderPage(<RecipeEditor />);

  expect(await screen.findByText(message)).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: 'Keep it' })).not.toBeInTheDocument();
});

it('shows a reader how the team email is set, with nothing to change', async () => {
  mockGet({ '/organizations/t1/digests/recipe': { recipe, draft: null } });
  renderPage(<RecipeEditor teamId="t1" canEdit={false} />);

  expect(await screen.findByText('Left out: politics')).toBeInTheDocument();
  expect(screen.queryByRole('button')).not.toBeInTheDocument();
  expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
});
