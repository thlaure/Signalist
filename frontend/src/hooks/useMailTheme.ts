import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import apiClient from '../api/client';
import type { MailTheme } from '../lib/mailTheme';

const themePath = (teamId?: string) =>
  teamId ? `/organizations/${teamId}/mail-theme` : '/user/mail-theme';

/** The look of the emails of a team, or of one's own without a team. */
export function useMailTheme(teamId?: string) {
  const client = useQueryClient();
  const path = themePath(teamId);
  // One change can reach several teams.
  const onSuccess = () => client.invalidateQueries({ queryKey: ['mail-theme'] });
  const theme = useQuery({
    queryKey: ['mail-theme', path],
    queryFn: async () => (await apiClient.get<MailTheme>(path)).data,
  });
  const save = useMutation({
    mutationFn: async (input: MailTheme & { everyTeam: boolean }) =>
      apiClient.put(path, input),
    onSuccess,
  });
  const reset = useMutation({
    mutationFn: async () => apiClient.delete(path),
    onSuccess,
  });

  return { theme, save, reset };
}

/** The server draws the email, so what is shown is what will be sent. */
export function useMailPreview(theme: MailTheme, teamId?: string) {
  return useQuery({
    queryKey: ['mail-preview', teamId, theme],
    queryFn: async ({ signal }) => {
      // Waits for the end of a word or of a move on the color wheel.
      await new Promise((resolve) => setTimeout(resolve, 300));
      signal.throwIfAborted();

      return (
        await apiClient.post<{ html: string }>(`${themePath(teamId)}/preview`, theme, { signal })
      ).data.html;
    },
    placeholderData: keepPreviousData,
    staleTime: Infinity,
    gcTime: 0,
    retry: false,
  });
}
