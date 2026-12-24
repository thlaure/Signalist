import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import apiClient from '../api/client';
import type { Screens } from '../lib/screen';

const DRAWING_REFRESH = 1_500;

/** The reading screen of the user, or the one a team shares. */
export function useScreen(teamId?: string) {
  const client = useQueryClient();
  const path = teamId ? `/organizations/${teamId}/screen` : '/screen';
  const queryKey = ['screen', teamId ?? null];
  const onSettled = () => client.invalidateQueries({ queryKey });

  const screens = useQuery({
    queryKey,
    queryFn: async () => (await apiClient.get<Screens>(path)).data,
    refetchInterval: ({ state }) =>
      state.data?.trial?.status === 'pending' ? DRAWING_REFRESH : false,
  });
  const ask = useMutation({
    mutationFn: async (words: string) => apiClient.put(`${path}/trial`, { words }),
    onSettled,
  });
  const keep = useMutation({
    mutationFn: async () => apiClient.post(`${path}/trial/keep`),
    onSettled,
  });
  const drop = useMutation({
    mutationFn: async () => apiClient.delete(`${path}/trial`),
    onSettled,
  });
  const reportFailure = useMutation({
    mutationFn: async (failure: { id: string; error: string }) =>
      apiClient.post(`${path}/trial/failure`, failure),
    onSettled,
  });
  const restoreOriginal = useMutation({
    mutationFn: async () => apiClient.delete(path),
    onSettled,
  });

  return { screens, ask, keep, drop, reportFailure, restoreOriginal };
}
