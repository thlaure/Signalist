import type { ReactElement } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { vi } from 'vitest';
import apiClient from '../api/client';
import type { PrivacyProfile } from '../api/privacy';
import type { Digest, Digests, Source, Sources } from '../lib/digest';

/** Renders a page with real hooks: only HTTP is replaced, see mockGet and mockPost. */
export function renderPage(page: ReactElement, path = '/') {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });

  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[path]}>{page}</MemoryRouter>
    </QueryClientProvider>
  );
}

/** Answers GET requests from a map of paths. Change the map to change the next answer. */
export function mockGet(answers: Record<string, unknown>) {
  return vi.spyOn(apiClient, 'get').mockImplementation(async (url) => {
    if (!(url in answers)) throw new Error(`Unexpected GET ${url}`);
    const answer = answers[url];
    if (answer instanceof Error) throw answer;

    return { data: answer };
  });
}

export function mockPost(answer: unknown = {}) {
  return vi.spyOn(apiClient, 'post').mockImplementation(async () => {
    if (answer instanceof Error) throw answer;

    return { data: answer };
  });
}

export function problem(slug: string, status: number, retryAfter?: number) {
  return Object.assign(new Error('internal English detail'), {
    problem: {
      type: `https://signalist.app/problems/${slug}`,
      title: slug,
      status,
      detail: 'internal English detail',
    },
    retryAfter: retryAfter ?? null,
  });
}

export function makeSource(overrides: Partial<Source> = {}): Source {
  return {
    id: 'source-1',
    title: 'Example blog',
    url: 'https://example.com/feed',
    status: 'active',
    lastError: null,
    errorCode: null,
    lastFetchedAt: '2026-12-24T09:00:00+00:00',
    ...overrides,
  };
}

export function makeSources(...items: Source[]): Sources {
  return { items, limit: 3, selectionRequired: false };
}

export function makeDigest(overrides: Partial<Digest> = {}): Digest {
  return {
    id: 'digest-1',
    team: null,
    kind: 'weekly',
    period: '2026-12-21',
    status: 'sent',
    sentAt: '2026-12-21T08:05:00+00:00',
    items: [
      {
        title: 'A new library opens',
        url: 'https://example.com/library',
        source: 'Example blog',
        summary: 'The town library opens in March.',
      },
    ],
    ...overrides,
  };
}

export function makeDigests(overrides: Partial<Digests> = {}): Digests {
  return {
    items: [],
    configured: true,
    nextRunAt: '2026-12-28T08:00:00+00:00',
    canRequestFirst: false,
    ...overrides,
  };
}

export function makeProfile(
  overrides: Partial<PrivacyProfile> = {}
): PrivacyProfile {
  return {
    id: 'user-1',
    email: 'owner@example.test',
    displayName: 'Owner',
    locale: 'en',
    processingRestricted: false,
    consent: { external_ai: false, newsletter: false },
    ...overrides,
  };
}

export const ACTIVATED = {
  external_ai: true,
  newsletter: true,
};
