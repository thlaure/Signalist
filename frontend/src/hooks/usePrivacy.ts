import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { privacyApi, type ConsentPurpose } from '../api/privacy';
import type { Locale } from '../lib/locale';

export type PrivacyChange =
  | { type: 'profile'; displayName: string; locale?: Locale }
  | { type: 'consent'; purpose: ConsentPurpose; granted: boolean }
  | { type: 'restrict'; restricted: boolean };

function applyChange(action: PrivacyChange): Promise<void> {
  switch (action.type) {
    case 'profile':
      return privacyApi.update({
        displayName: action.displayName,
        locale: action.locale,
      });
    case 'consent':
      return privacyApi.consent(action.purpose, action.granted);
    case 'restrict':
      return privacyApi.restrict(action.restricted);
  }
}

export function usePrivacy() {
  const client = useQueryClient();
  const profile = useQuery({ queryKey: ['privacy'], queryFn: privacyApi.profile });
  const change = useMutation({
    mutationFn: applyChange,
    onSuccess: () =>
      Promise.all([
        client.invalidateQueries({ queryKey: ['privacy'] }),
        client.invalidateQueries({ queryKey: ['digests'] }),
        // The email of a team waits for its members to turn it on.
        client.invalidateQueries({ queryKey: ['teams'] }),
      ]),
  });
  const remove = useMutation({
    mutationFn: privacyApi.delete,
    // The password must not stay in memory once the page is closed.
    gcTime: 0,
  });
  const download = useMutation({ mutationFn: privacyApi.export });

  return { profile, change, remove, download };
}
