import { useMutation, useQueryClient } from '@tanstack/react-query';
import apiClient from '../api/client';
import type { DeliverySchedule } from '../lib/schedule';

/** Of the user's own email, or of the one of a team. */
export function useMailSchedule(teamId?: string) {
  const client = useQueryClient();
  const path = teamId ? `/organizations/${teamId}` : '/user';

  return useMutation({
    mutationFn: async (schedule: DeliverySchedule) =>
      apiClient.put(`${path}/mail-schedule`, schedule),
    onSuccess: () =>
      Promise.all([
        client.invalidateQueries({ queryKey: teamId ? ['teams', teamId] : ['privacy'] }),
        client.invalidateQueries({ queryKey: ['digests'] }),
      ]),
  });
}
