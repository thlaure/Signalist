import {
  useMutation,
  useQuery,
  useQueryClient,
  type QueryClient,
} from '@tanstack/react-query';
import apiClient from '../api/client';
import {
  applyMark,
  type ArticleMark,
  type Digest,
  type Digests,
  type DiscardedArticle,
  type Sources,
  type TeamDigests,
} from '../lib/digest';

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

/** Only while something is about to change: a digest in the works, or the first one about to unlock. */
function digestsRefreshInterval(digests: TeamDigests | Digests | undefined): number | false {
  if (!digests) return false;

  const setup = 'setup' in digests ? digests.setup : null;
  const isAboutToUnlock =
    setup?.sources === 'waiting' || (setup?.blocker === 'soon' && !setup.digest);

  return isAboutToUnlock || digests.items.some(({ isInProgress }) => isInProgress)
    ? DIGEST_REFRESH
    : false;
}

/** Where the sources live: those of the user, or those of one team. */
function sourcesPath(teamId?: string): string {
  return teamId ? `/organizations/${teamId}/sources` : '/sources';
}

export function useSources(teamId?: string, isEnabled = true) {
  const client = useQueryClient();
  const onSuccess = () => refreshSources(client);
  const path = sourcesPath(teamId);

  const list = useQuery({
    queryKey: ['sources', teamId ?? null],
    queryFn: async () => (await apiClient.get<Sources>(path)).data,
    enabled: isEnabled,
    refetchInterval: ({ state: { data } }) =>
      data?.items.some(({ state }) => state === 'searching') ? SOURCE_REFRESH : false,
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

export function useTeamDigests(teamId: string) {
  return useQuery({
    queryKey: ['digests', 'team', teamId],
    queryFn: async () =>
      (await apiClient.get<TeamDigests>(`/organizations/${teamId}/digests`)).data,
    refetchInterval: (query) => digestsRefreshInterval(query.state.data),
  });
}

/** The page shows the mark before the server has it. */
function useArticleMark<Input extends { url: string | null }>(
  digestId: string,
  path: 'read' | 'rating',
  toChange: (input: Input) => ArticleMark['change']
) {
  const client = useQueryClient();

  return useMutation({
    mutationFn: async (input: Input) => apiClient.put(`/digests/${digestId}/${path}`, input),
    onMutate: (input) =>
      client.setQueriesData<Digest | TeamDigests | Digests>(
        { queryKey: ['digests'] },
        (data) => data && applyMark(data, { digestId, url: input.url, change: toChange(input) })
      ),
    // The page showed a mark the server does not have.
    onError: () => client.invalidateQueries({ queryKey: ['digests'] }),
  });
}

export function useMarkRead(digestId: string) {
  return useArticleMark(
    digestId,
    'read',
    ({ isRead }: { url: string | null; isRead: boolean }) => ({ isRead })
  );
}

export function useRateArticle(digestId: string) {
  return useArticleMark(
    digestId,
    'rating',
    ({ isUseful }: { url: string; isUseful: boolean | null }) => ({ isUseful })
  );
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
    refetchInterval: ({ state: { data } }) => (data?.isInProgress ? DIGEST_REFRESH : false),
  });
}

export function useDiscardedArticles(digestId: string, isEnabled: boolean) {
  return useQuery({
    queryKey: ['discarded', digestId],
    queryFn: async () =>
      (await apiClient.get<DiscardedArticle[]>(`/digests/${digestId}/discarded`)).data,
    enabled: isEnabled,
    // An email that has left does not change.
    staleTime: Infinity,
  });
}
