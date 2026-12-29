import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import apiClient from '../api/client';
import type { Tickets, TicketKind } from '../lib/tickets';

const PENDING_REFRESH = 5_000;

export function useSupport() {
  const client = useQueryClient();
  const onSettled = () => client.invalidateQueries({ queryKey: ['tickets'] });
  const list = useQuery({
    queryKey: ['tickets'],
    queryFn: async () => (await apiClient.get<Tickets>('/tickets')).data,
    refetchInterval: ({ state: { data } }) =>
      data?.items.some(({ url }) => !url) ? PENDING_REFRESH : false,
  });
  const vote = useMutation({
    mutationFn: async ({ id, wanted }: { id: string; wanted: boolean }) =>
      wanted
        ? apiClient.put(`/tickets/${id}/vote`)
        : apiClient.delete(`/tickets/${id}/vote`),
    onSettled,
  });
  const create = useMutation({
    mutationFn: async (input: { kind: TicketKind; title: string; body: string }) =>
      apiClient.post('/tickets', input),
    onSettled,
  });
  const contact = useMutation({
    mutationFn: async (message: string) => apiClient.post('/contact', { message }),
  });

  return { list, vote, create, contact };
}
