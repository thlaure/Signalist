import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import apiClient from '../api/client';

export interface Recipe {
  words: string;
  maxArticles: number | null;
  avoid: string[];
  prefer: string[];
  style: 'normal' | 'short' | 'simple';
}

export interface RecipePreview {
  /** Only the first articles are summarised. */
  items: { title: string; url: string; source: string; summary: string | null }[];
  leftOut: string[];
}

export type RecipeDraft = { words: string } & (
  | { status: 'pending' | 'failed' | 'not_understood' }
  | { status: 'ready'; recipe: Recipe; preview: RecipePreview }
);

export interface RecipeState {
  recipe: Recipe | null;
  draft: RecipeDraft | null;
}

const DRAFT_REFRESH = 2_000;

/** How the user, or one team, asked for the weekly email. */
export function useRecipe(teamId?: string) {
  const client = useQueryClient();
  const queryKey = ['recipe', teamId ?? null];
  const path = teamId
    ? `/organizations/${teamId}/digests/recipe`
    : '/digests/recipe';
  const onSettled = () => client.invalidateQueries({ queryKey });

  const state = useQuery({
    queryKey,
    queryFn: async () => (await apiClient.get<RecipeState>(path)).data,
    refetchInterval: (query) =>
      query.state.data?.draft?.status === 'pending' ? DRAFT_REFRESH : false,
  });
  const tryWords = useMutation({
    mutationFn: async (words: string) =>
      apiClient.put(`${path}/draft`, { words }),
    onSettled,
  });
  const keep = useMutation({
    mutationFn: async () => apiClient.post(`${path}/draft/keep`),
    onSettled,
  });
  const discard = useMutation({
    mutationFn: async () => apiClient.delete(`${path}/draft`),
    onSettled,
  });
  const reset = useMutation({
    mutationFn: async () => apiClient.delete(path),
    onSettled,
  });

  return { state, tryWords, keep, discard, reset };
}
