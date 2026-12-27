import { useReducer } from 'react';
import { readArticles, toggleReadArticle } from '../lib/readArticles';
import { usePrivacy } from './usePrivacy';

export function useReadArticles() {
  const userId = usePrivacy().profile.data?.id;
  const [, refresh] = useReducer((count: number) => count + 1, 0);
  const urls = userId ? readArticles(userId) : [];

  return {
    isRead: (url: string) => urls.includes(url),
    toggle: (url: string) => {
      if (userId) toggleReadArticle(userId, url);
      refresh();
    },
  };
}
