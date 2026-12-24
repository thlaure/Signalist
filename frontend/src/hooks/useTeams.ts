import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import apiClient from '../api/client';
import type {
  OwnInvitation,
  Team,
  TeamFirstDigest,
  TeamRole,
  TeamSummary,
} from '../lib/team';

const FIRST_DIGEST_REFRESH = 5_000;

/** Every change refreshes all that concerns teams: lists are short and rarely open. */
function useTeamMutation<Input, Output>(
  mutationFn: (input: Input) => Promise<Output>
) {
  const client = useQueryClient();

  return useMutation({
    mutationFn,
    onSettled: () => client.invalidateQueries({ queryKey: ['teams'] }),
  });
}

export function useTeams() {
  return useQuery({
    queryKey: ['teams', 'list'],
    queryFn: async () => (await apiClient.get<TeamSummary[]>('/organizations')).data,
  });
}

export function useCreateTeam() {
  return useTeamMutation(
    async (name: string) =>
      (await apiClient.post<TeamSummary>('/organizations', { name })).data
  );
}

export function useTeam(id: string) {
  const path = `/organizations/${id}`;
  const team = useQuery({
    queryKey: ['teams', id],
    queryFn: async () => (await apiClient.get<Team>(path)).data,
  });
  const invite = useTeamMutation(async (email: string) =>
    apiClient.post(`${path}/invitations`, { email, role: 'curator' })
  );
  const cancelInvitation = useTeamMutation(async (invitationId: string) =>
    apiClient.delete(`${path}/invitations/${invitationId}`)
  );
  const changeRole = useTeamMutation(
    async ({ memberId, role }: { memberId: string; role: TeamRole }) =>
      apiClient.patch(`${path}/members/${memberId}`, { role })
  );
  const removeMember = useTeamMutation(async (memberId: string) =>
    apiClient.delete(`${path}/members/${memberId}`)
  );

  return { team, invite, cancelInvitation, changeRole, removeMember };
}

export function useLeaveTeam(id: string) {
  const client = useQueryClient();

  return useMutation({
    mutationFn: async () => apiClient.post(`/organizations/${id}/leave`),
    onSuccess: () => {
      // The page is about to close: asking again for a team one has left would only fail.
      client.removeQueries({ queryKey: ['teams', id] });

      return client.invalidateQueries({ queryKey: ['teams', 'list'] });
    },
  });
}

export function useTeamFirstDigest(id: string) {
  const client = useQueryClient();
  const path = `/organizations/${id}/digests/first`;
  const state = useQuery({
    queryKey: ['teams', id, 'first-digest'],
    queryFn: async () => (await apiClient.get<TeamFirstDigest>(path)).data,
    refetchInterval: ({ state: { data } }) =>
      data?.reason === 'source-not-read-yet' ? FIRST_DIGEST_REFRESH : false,
  });
  const request = useMutation({
    mutationFn: async () => apiClient.post(path),
    onSettled: () =>
      Promise.all([
        client.invalidateQueries({ queryKey: ['teams', id] }),
        client.invalidateQueries({ queryKey: ['digests'] }),
      ]),
  });

  return { state, request };
}

export function useOwnInvitations() {
  const list = useQuery({
    queryKey: ['teams', 'invitations'],
    queryFn: async () =>
      (await apiClient.get<OwnInvitation[]>('/organizations/invitations')).data,
  });
  const accept = useTeamMutation(
    async ({ id, signature }: { id: string; signature?: string }) =>
      (
        await apiClient.post<TeamSummary>(
          `/organizations/invitations/${encodeURIComponent(id)}/accept`,
          null,
          { params: signature ? { signature } : {} }
        )
      ).data
  );
  const decline = useTeamMutation(async (id: string) =>
    apiClient.delete(`/organizations/invitations/${encodeURIComponent(id)}`)
  );

  return { list, accept, decline };
}
