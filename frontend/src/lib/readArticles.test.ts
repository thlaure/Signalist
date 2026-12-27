import { expect, it } from 'vitest';
import { readArticles, toggleReadArticle } from './readArticles';

it('keeps the marks of each person apart', () => {
  toggleReadArticle('ana', 'https://example.com/1');

  expect(readArticles('ana')).toEqual(['https://example.com/1']);
  expect(readArticles('bob')).toEqual([]);
  toggleReadArticle('ana', 'https://example.com/1');
  expect(readArticles('ana')).toEqual([]);
});

it('forgets the oldest marks rather than growing for ever', () => {
  for (let index = 0; index <= 500; index++) toggleReadArticle('ana', `${index}`);

  expect(readArticles('ana')).toHaveLength(500);
  expect(readArticles('ana')).not.toContain('0');
});

it('survives a damaged memory', () => {
  localStorage.setItem('signalist:read:ana', '{oops');

  expect(readArticles('ana')).toEqual([]);
});
