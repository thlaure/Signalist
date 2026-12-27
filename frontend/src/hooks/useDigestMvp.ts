import {
  useMutation,
  useQuery,
  useQueryClient,
  type QueryClient,
} from '@tanstack/react-query';
import apiClient from '../api/client';
import {
  isInProgress,
  isReadable,
  personalDigests,
  sourceState,
  type Digest,
  type Digests,
  type Sources,
} from '../lib/digest';

const IDLE_REFRESH = 30_000;
const DIGEST_REFRESH = 5_000;
const SOURCE_REFRESH = 3_000;

function refreshSources(client: QueryClient) {
  return Promise.all([
    client.invalidateQueries({ queryKey: ['sources'] }),
    client.invalidateQueries({ queryKey: ['billing'] }),
    client.invalidateQueries({ queryKey: ['digests'] }),
    client.invalidateQueries({ queryKey: ['teams'] }),
  ]);
}

function sourcesRefreshInterval(sources: Sources | undefined): number {
  const isReading = sources?.items.some(
    (source) => sourceState(source) === 'searching'
  );

  return isReading ? SOURCE_REFRESH : IDLE_REFRESH;
}

/** Fast while something is about to change: a digest in the works, or the first one about to unlock. */
function digestsRefreshInterval(digests: Digests | undefined): number {
  if (!digests) return IDLE_REFRESH;

  const isWaitingToUnlock =
    !personalDigests(digests.items).some(isReadable) && !digests.canRequestFirst;

  return isWaitingToUnlock || digests.items.some(isInProgress)
    ? DIGEST_REFRESH
    : IDLE_REFRESH;
}

/** Where the sources live: those of the user, or those of one team. */
function sourcesPath(teamId?: string): string {
  return teamId ? `/organizations/${teamId}/sources` : '/sources';
}

export function useSources(teamId?: string) {
  const client = useQueryClient();
  const onSuccess = () => refreshSources(client);
  const path = sourcesPath(teamId);

  const list = useQuery({
    queryKey: ['sources', teamId ?? null],
    queryFn: async () => (await apiClient.get<Sources>(path)).data,
    refetchInterval: (query) => sourcesRefreshInterval(query.state.data),
  });
  const remove = useMutation({
    mutationFn: async (id: string) => apiClient.delete(`${path}/${id}`),
    onSuccess,
  });
  const select = useMutation({
    mutationFn: async (ids: string[]) =>
      apiClient.put(`${path}/selection`, { ids }),
    onSuccess,
  });

  return { list, remove, select };
}

export function useAddSource(teamId?: string) {
  const client = useQueryClient();

  return useMutation({
    mutationFn: async (url: string) => apiClient.post(sourcesPath(teamId), { url }),
    onSuccess: () => refreshSources(client),
  });
}

export function useDigests() {
  return useQuery({
    queryKey: ['digests'],
    queryFn: async () => (await apiClient.get<Digests>('/digests')).data,
    refetchInterval: (query) => digestsRefreshInterval(query.state.data),
  });
}

export function useRequestFirstDigest() {
  const client = useQueryClient();

  return useMutation({
    mutationFn: async () =>
      (await apiClient.post<Digest>('/digests/first')).data,
    // Also after a 409: the page was out of date.
    onSettled: () => client.invalidateQueries({ queryKey: ['digests'] }),
  });
}

export function useDigest(id: string | undefined) {
  return useQuery({
    queryKey: ['digests', id],
    queryFn: async () => (await apiClient.get<Digest>(`/digests/${id}`)).data,
    enabled: !!id,
    refetchInterval: ({ state }) =>
      state.data && isInProgress(state.data) ? DIGEST_REFRESH : false,
  });
}
