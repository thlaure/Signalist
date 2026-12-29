import { useMutation, useQueryClient } from '@tanstack/react-query';
import apiClient from '../api/client';

/** Of the user, or of a team. */
export function useReadingGoal(teamId?: string) {
  const client = useQueryClient();
  const path = teamId ? `/organizations/${teamId}` : '/user';

  return useMutation({
    mutationFn: async (goal: string) => apiClient.put(`${path}/reading-goal`, { goal }),
    onSuccess: () =>
      client.invalidateQueries({ queryKey: teamId ? ['teams', teamId] : ['privacy'] }),
  });
}
