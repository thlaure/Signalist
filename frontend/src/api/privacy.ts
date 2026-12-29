import apiClient from './client';
import type { Locale } from '../lib/locale';
import type { MailSchedule } from '../lib/schedule';

export type ConsentPurpose = 'external_ai' | 'newsletter';
export interface PrivacyProfile {
  id: string;
  email: string;
  displayName: string;
  locale: Locale;
  processingRestricted: boolean;
  /** Whether the weekly email arrives. */
  mail: 'on' | 'off' | 'paused';
  consent: Record<ConsentPurpose, boolean>;
  schedule: MailSchedule;
  /** What they look for in the articles, in their own words. */
  readingGoal: string | null;
}

export const privacyApi = {
  profile: async (): Promise<PrivacyProfile> => (await apiClient.get('/user/profile')).data,
  update: async (input: { displayName: string; locale?: Locale }): Promise<void> => {
    await apiClient.put('/user/profile', input);
  },
  consent: async (purpose: ConsentPurpose, granted: boolean): Promise<void> => { await apiClient.post('/user/consent', { purpose, granted }); },
  restrict: async (restricted: boolean): Promise<void> => { await apiClient.post('/user/restrict-processing', { restricted }); },
  export: async (): Promise<unknown> => (await apiClient.get('/user/data-export')).data,
  delete: async (password: string): Promise<void> => { await apiClient.delete('/user/account', { data: { password } }); },
};
