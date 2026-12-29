import { useEffect, useState } from 'react';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import apiClient from '../api/client';
import type { Ticket, Tickets, TicketKind } from '../lib/tickets';

const PENDING_REFRESH = 5_000;
const TYPING_PAUSE = 300;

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

/** The tickets that look like the title being typed. */
export function useSimilarTickets(title: string): Ticket[] {
  const [wanted, setWanted] = useState('');
  useEffect(() => {
    const timer = setTimeout(() => setWanted(title.trim()), TYPING_PAUSE);

    return () => clearTimeout(timer);
  }, [title]);
  const { data } = useQuery({
    queryKey: ['tickets', 'similar', wanted],
    queryFn: async ({ signal }) =>
      (await apiClient.get<Ticket[]>('/tickets/similar', { params: { title: wanted }, signal })).data,
    enabled: wanted !== '',
    placeholderData: keepPreviousData,
  });

  return title.trim() && data ? data : [];
}
