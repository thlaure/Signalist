import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import apiClient from '../api/client';

export interface AgentKey {
  id: string;
  name: string;
  expiresAt: string;
  lastUsedAt: string | null;
}

export interface NewAgentKey extends AgentKey {
  /** Only in the answer that creates the key. */
  token: string;
}

interface AgentKeyList {
  items: AgentKey[];
  canCreate: boolean;
  /** Where agents connect. */
  url: string;
}

const PATH = '/user/agent-keys';

export function useAgentKeys() {
  const client = useQueryClient();
  const onSettled = () => client.invalidateQueries({ queryKey: ['agent-keys'] });

  const list = useQuery({
    queryKey: ['agent-keys'],
    queryFn: async () => (await apiClient.get<AgentKeyList>(PATH)).data,
  });
  const create = useMutation({
    mutationFn: async (name: string) =>
      (await apiClient.post<NewAgentKey>(PATH, { name })).data,
    onSettled,
    // The secret must not stay in memory once its page is closed.
    gcTime: 0,
  });
  const revoke = useMutation({
    mutationFn: async (id: string) => apiClient.delete(`${PATH}/${id}`),
    onSettled,
  });

  return { list, create, revoke };
}
